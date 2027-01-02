import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createHmac,createHash,randomBytes,randomUUID } from 'node:crypto';
import { compile,loadSnapshot } from './schema-compiler.mjs';
import { installListingInquiryRequestTable,submitListingInquiry } from './listing-inquiry.mjs';
import { installBridgeNonceTable,signingText } from './bridge-worker.mjs';

test('guest inquiry writes actual listing, attribution and audit atomically with concurrent replay',async()=>{
  const backend=randomBytes(32),scheduler=randomBytes(32);
  const names=['bridge-worker.mjs','booking-domain.mjs','financial-projection.mjs','payment-domain.mjs','hold-expiry-domain.mjs','principal-domain.mjs','permission-catalog.mjs','session-domain.mjs','public-venues.mjs','listing-inquiry.mjs'];
  const modules=Object.fromEntries(await Promise.all(names.map(async name=>[name,{type:'esm',contents:await readFile(new URL(name,import.meta.url),'utf8')}])));
  const val=value=>({type:'text',value});
  const mf=new Miniflare({workers:[{config:{name:'listing-inquiry-qa',compatibilityDate:'2026-12-17',manifest:{mainModule:'bridge-worker.mjs',modules},env:{
    DB:{type:'d1',id:'listing-inquiry-qa'},RIWAJ_BRIDGE_MODE:val('local-qa'),RIWAJ_BILLING_ENABLED:val('false'),RIWAJ_KITCHEN_ENABLED:val('false'),
    RIWAJ_BACKEND_KEY_HEX:val(backend.toString('hex')),RIWAJ_SCHEDULER_KEY_HEX:val(scheduler.toString('hex'))}}}],cf:false,enableDevRegistry:false,host:'127.0.0.1'});
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));await installListingInquiryRequestTable(db);await installBridgeNonceTable(db);
    const tenant=randomUUID(),other=randomUUID(),venue=randomUUID(),hall=randomUUID();
    await db.batch([
      db.prepare("INSERT INTO tenants(id,name,slug,is_active,verification_status,subscription_status,marketplace_visible) VALUES(?,'Synthetic A','ta',1,'APPROVED','ACTIVE',0),(?,'Synthetic B','tb',1,'APPROVED','ACTIVE',1)").bind(tenant,other),
      db.prepare("INSERT INTO venues(id,tenant_id,name,slug,is_active) VALUES(?,?,'Synthetic venue','va',1)").bind(venue,tenant),
      db.prepare("INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,min_capacity,max_capacity,is_active,listing_status) VALUES(?,?,?,'Synthetic Hall','qa-hall',0,10,100,1,'LISTED')").bind(hall,tenant,venue),
    ]);
    const t={source:'qa',referral_code:null,utm_source:'synthetic',utm_medium:null,utm_campaign:null,utm_term:null,utm_content:null,landing_page:'http://localhost/hall/qa-hall',referrer:null};
    const now=new Date('2027-01-02T12:00:00Z');
    const q={requestKey:randomUUID(),scope:randomBytes(32).toString('hex'),tenantId:tenant,hallId:hall,name:'Synthetic guest',phone:'03000000000',email:'guest@example.test',message:'Synthetic inquiry only.',ip:'127.0.0.1',
      attribution:{...t,first_touch:t,last_touch:t,first_touched_at:'2027-01-02 11:00:00',last_touched_at:null}};
    const count=async table=>(await db.prepare('SELECT count(*) AS n FROM '+table).first()).n;
    const counts=async()=>Promise.all(['listing_inquiries','lead_attributions','audit_logs','d1_listing_inquiry_requests'].map(count));
    const [a,b]=await Promise.all([submitListingInquiry(db,q,now),submitListingInquiry(db,q,now)]);
    assert.equal(a.inquiryId,b.inquiryId);assert.equal([a,b].filter(x=>x.replayed).length,1);
    assert.deepEqual(await counts(),[1,1,1,1]);
    const inquiry=await db.prepare('SELECT * FROM listing_inquiries WHERE id=?').bind(a.inquiryId).first();
    assert.equal(inquiry.purpose,'BOOKING');assert.equal(inquiry.status,'NEW');assert.equal(inquiry.tenant_id,tenant);
    assert.equal(inquiry.handled_by,null);assert.equal(inquiry.contacted_at,null);
    const attribution=await db.prepare('SELECT * FROM lead_attributions WHERE lead_id=?').bind(a.inquiryId).first();
    assert.equal(attribution.lead_type,'VENDOR_INQUIRY');assert.equal(attribution.tenant_id,tenant);assert.equal(attribution.user_id,null);
    assert.equal(attribution.utm_source,'synthetic');assert.deepEqual(JSON.parse(attribution.first_touch),t);
    assert.equal(attribution.first_touched_at,'2027-01-02 11:00:00');assert.equal(attribution.last_touched_at,'2027-01-02 12:00:00');
    const audit=await db.prepare('SELECT * FROM audit_logs').first();
    assert.equal(audit.action,'LISTING_INQUIRY');assert.equal(audit.description,'Inquiry for [Synthetic Hall] from Synthetic guest.');
    assert.equal(audit.entity_id,hall);assert.equal(audit.user_id,null);
    await assert.rejects(submitListingInquiry(db,{...q,message:'Changed synthetic message'},now));
    await assert.rejects(submitListingInquiry(db,{...q,scope:randomBytes(32).toString('hex')},now));
    await assert.rejects(submitListingInquiry(db,{...q,requestKey:randomUUID(),tenantId:other},now));
    await db.prepare("UPDATE halls SET listing_status='WITHDRAWN' WHERE id=?").bind(hall).run();
    await assert.rejects(submitListingInquiry(db,{...q,requestKey:randomUUID()},now));
    assert.equal((await submitListingInquiry(db,q,now)).inquiryId,a.inquiryId); // past acknowledged save, not new eligibility
    await db.prepare("UPDATE halls SET listing_status='LISTED' WHERE id=?").bind(hall).run();
    await db.prepare("UPDATE tenants SET subscription_status='TRIAL',trial_ends_at='2027-01-02 11:59:59' WHERE id=?").bind(tenant).run();
    await assert.rejects(submitListingInquiry(db,{...q,requestKey:randomUUID()},now));
    await db.prepare("UPDATE tenants SET subscription_status='ACTIVE',trial_ends_at=NULL WHERE id=?").bind(tenant).run();
    await db.prepare("CREATE TRIGGER injected_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic failure'); END").run();
    await assert.rejects(submitListingInquiry(db,{...q,requestKey:randomUUID()},now));assert.deepEqual(await counts(),[1,1,1,1]);
    await db.prepare('DROP TRIGGER injected_failure').run();
    const path='/internal/v1/listing-inquiry';
    const envelope=(cmd,keyId,key)=>{
      const body=JSON.stringify(cmd),stamp=String(Math.floor(Date.now()/1000)),nonce=randomBytes(16).toString('hex');
      const signature=createHmac('sha256',key).update(signingText(keyId,'POST',path,stamp,nonce,createHash('sha256').update(body).digest('hex'))).digest('hex');
      return {method:'POST',body,headers:{'content-type':'application/json','x-riwaj-key-id':keyId,'x-riwaj-timestamp':stamp,'x-riwaj-nonce':nonce,'x-riwaj-signature':signature}};
    };
    const newCmd={...q,requestKey:randomUUID()};
    assert.equal((await mf.dispatchFetch('http://localhost'+path,envelope(newCmd,'scheduler',scheduler))).status,401);
    const response=await mf.dispatchFetch('http://localhost'+path,envelope(newCmd,'backend',backend));
    assert.equal(response.status,200);const saved=(await response.json()).data;
    assert.equal(saved.saved,true);assert.deepEqual(Object.keys(saved).sort(),['inquiryId','replayed','saved']);
    assert.deepEqual(await counts(),[2,2,2,2]);
    assert.equal(await count('bookings'),0);assert.equal(await count('payments'),0);
  }finally{await mf.dispose();}
});
