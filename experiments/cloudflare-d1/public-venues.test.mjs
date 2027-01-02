import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createHmac,createHash,randomBytes } from 'node:crypto';
import { loadSnapshot, compile } from './schema-compiler.mjs';
import { searchPublicVenues } from './public-venues.mjs';
import { installBridgeNonceTable,signingText } from './bridge-worker.mjs';

test('actual schema public venue projection matches eligibility, search, order, cap and signed boundary',async()=>{
  const backend=randomBytes(32),scheduler=randomBytes(32);
  const names=['bridge-worker.mjs','booking-domain.mjs','financial-projection.mjs','payment-domain.mjs','hold-expiry-domain.mjs','principal-domain.mjs','permission-catalog.mjs','session-domain.mjs','public-venues.mjs','listing-inquiry.mjs'];
  const modules=Object.fromEntries(await Promise.all(names.map(async name=>[name,{type:'esm',contents:await readFile(new URL(name,import.meta.url),'utf8')}])));
  const val=value=>({type:'text',value});
  const mf=new Miniflare({workers:[{config:{name:'public-venues-qa',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'bridge-worker.mjs',modules},env:{DB:{type:'d1',id:'public-venues-qa'},
    RIWAJ_BRIDGE_MODE:val('local-qa'),RIWAJ_BILLING_ENABLED:val('false'),RIWAJ_KITCHEN_ENABLED:val('false'),
    RIWAJ_BACKEND_KEY_HEX:val(backend.toString('hex')),RIWAJ_SCHEDULER_KEY_HEX:val(scheduler.toString('hex'))}}}],cf:false,enableDevRegistry:false,host:'127.0.0.1'});
  try{
    const db=await mf.getD1Database('DB');await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));await installBridgeNonceTable(db);
    const now=new Date('2027-01-02T12:00:00Z'),cmd={query:'',city:''};
    async function add(id,name,{active=1,verification='APPROVED',status='ACTIVE',visible=1,expires=null,trial=null,venueActive=1,hallActive=1,listing='LISTED',city='Lahore',tagline=null,description=null,venueTenant=id}={}){
      await db.batch([
        db.prepare('INSERT INTO tenants(id,name,slug,is_active,verification_status,subscription_status,marketplace_visible,subscription_expires_at,trial_ends_at) VALUES(?,?,?,?,?,?,?,?,?)').bind(id,'Synthetic '+id,id,active,verification,status,visible,expires,trial),
        db.prepare('INSERT INTO venues(id,tenant_id,name,slug,is_active,city) VALUES(?,?,?,?,?,?)').bind('v'+id,venueTenant,'Synthetic '+id,'v'+id,venueActive,city),
        db.prepare('INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,min_capacity,max_capacity,is_active,listing_status,tagline,description) VALUES(?,?,?,?,?,0,?,?,?, ?,?,?)').bind('h'+id,id,'v'+id,name,'hall-'+id,10,100,hallActive,listing,tagline,description)
      ]);
    }
    await add('a','Alpha Hall',{description:'Garden reception',tagline:'Outdoor'});
    await add('b','Beta Hall',{city:'Karachi',description:'Garden reception'});
    await add('c','Grace Hall',{status:'GRACE_PERIOD',expires:'2026-12-30 12:00:00'});
    await add('d','Trial Hall',{status:'TRIAL',trial:'2027-01-02 12:00:00'});
    await add('e','Expired Paid',{expires:'2026-12-30 11:59:59'});
    await add('f','Expired Trial',{status:'TRIAL',trial:'2027-01-02 11:59:59'});
    await add('g','Hidden Hall',{visible:0});
    await add('h','Suspended Hall',{verification:'SUSPENDED'});
    await add('i','Venue Inactive',{venueActive:0});
    await add('j','Hall Withdrawn',{listing:'WITHDRAWN'});
    await add('k','Tenant Inactive',{active:0});
    await add('l','Hall Inactive',{hallActive:0});
    await add('m','Cross Tenant',{venueTenant:'a'});
    await add('n','Subscription Locked',{status:'SUSPENDED'});
    const result=await searchPublicVenues(db,cmd,now);
    assert.deepEqual(result.venues.map(r=>r.name),['Alpha Hall','Beta Hall','Grace Hall','Trial Hall']);
    assert.deepEqual(result.venues[0],{name:'Alpha Hall',slug:'hall-a',tagline:'Outdoor',summary:'Garden reception',city:'Lahore',minimumCapacity:10,maximumCapacity:100});
    assert.deepEqual((await searchPublicVenues(db,{query:'GARDEN',city:'lah'},now)).venues.map(r=>r.name),['Alpha Hall']);
    assert.deepEqual((await searchPublicVenues(db,{query:'outdoor',city:''},now)).venues.map(r=>r.name),['Alpha Hall']);
    await assert.rejects(searchPublicVenues(db,{query:'%',city:''},now));
    await add('unicode','Nonascii Hall',{description:'Café'});await assert.rejects(searchPublicVenues(db,cmd,now));
    await db.prepare("UPDATE tenants SET marketplace_visible=0 WHERE id='unicode'").run();
    await add('tie','ALPHA HALL');await assert.rejects(searchPublicVenues(db,cmd,now));await db.prepare("UPDATE tenants SET marketplace_visible=0 WHERE id='tie'").run();
    const path='/internal/v1/public-venues';
    const envelope=(q,keyId,key)=>{
      const body=JSON.stringify(q),time=String(Math.floor(Date.now()/1000)),nonce=randomBytes(16).toString('hex');
      const signature=createHmac('sha256',key).update(signingText(keyId,'POST',path,time,nonce,createHash('sha256').update(body).digest('hex'))).digest('hex');
      return {method:'POST',body,headers:{'content-type':'application/json','x-riwaj-key-id':keyId,'x-riwaj-timestamp':time,'x-riwaj-nonce':nonce,'x-riwaj-signature':signature}};
    };
    assert.equal((await mf.dispatchFetch('http://localhost'+path,envelope(cmd,'scheduler',scheduler))).status,401);
    const response=await mf.dispatchFetch('http://localhost'+path,envelope({query:'garden',city:'Lahore'},'backend',backend));
    assert.equal(response.status,200);assert.deepEqual((await response.json()).data.venues.map(r=>r.name),['Alpha Hall']);
    // Test output limit, not a prematurely limited query.
    for(let i=0;i<11;i++)await add('extra'+i,'Zed '+String(i).padStart(2,'0'));
    assert.equal((await searchPublicVenues(db,cmd,now)).count,10);
    await add('huge','Huge Hall',{description:'x'.repeat(4097)});await assert.rejects(searchPublicVenues(db,cmd,now));
    await db.prepare("UPDATE tenants SET marketplace_visible=0 WHERE id='huge'").run();
    // Create 90 extra eligible halls sharing one venue/tenant.
    await db.batch(Array.from({length:90},(_,i)=>db.prepare('INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,min_capacity,max_capacity,listing_status) VALUES(?,?,?,?,?,0,10,100,?)').bind('cap'+i,'a','va','Excess '+i,'cap-'+i,'LISTED')));
    await assert.rejects(searchPublicVenues(db,cmd,now));
  }finally{await mf.dispose();}
});
