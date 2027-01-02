import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { randomBytes, createCipheriv, createHmac,createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { installSessionTable, sessionOperation } from './session-domain.mjs';
import { installBridgeNonceTable,signingText } from './bridge-worker.mjs';

test('QA session lifecycle uses AEAD-only persistence, CAS, expiry, tombstones and atomic rotation',async()=>{
  const keys={backend:randomBytes(32),session:randomBytes(32),scheduler:randomBytes(32)},dataKey=randomBytes(32);
  const names=['bridge-worker.mjs','booking-domain.mjs','financial-projection.mjs','payment-domain.mjs','hold-expiry-domain.mjs','principal-domain.mjs','permission-catalog.mjs','session-domain.mjs','public-venues.mjs','listing-inquiry.mjs'];
  const modules=Object.fromEntries(await Promise.all(names.map(async name=>[name,{type:'esm',contents:await readFile(new URL(name,import.meta.url),'utf8')}])));
  const val=value=>({type:'text',value});
  const mf=new Miniflare({workers:[{config:{name:'session-qa',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'bridge-worker.mjs',modules},env:{DB:{type:'d1',id:'session-qa'},
    RIWAJ_BRIDGE_MODE:val('local-qa'),RIWAJ_BILLING_ENABLED:val('false'),RIWAJ_KITCHEN_ENABLED:val('false'),
    RIWAJ_SESSION_MODE:val('local-qa'),RIWAJ_BACKEND_KEY_HEX:val(keys.backend.toString('hex')),
    RIWAJ_SCHEDULER_KEY_HEX:val(keys.scheduler.toString('hex')),RIWAJ_SESSION_KEY_HEX:val(keys.session.toString('hex'))}}}],cf:false,enableDevRegistry:false,host:'127.0.0.1'});
  try{
    const db=await mf.getD1Database('DB');await installSessionTable(db);await installBridgeNonceTable(db);
    const id=()=>randomBytes(32).toString('hex');
    const encrypted=(i,v,plain='synthetic test payload')=>{
      const iv=randomBytes(12),c=createCipheriv('aes-256-gcm',dataKey,iv);
      c.setAAD(Buffer.from('riwaj-session-v1:'+i+':'+v));
      return Buffer.concat([iv,c.update(plain),c.final(),c.getAuthTag()]).toString('base64');
    };
    const route='/internal/v1/session';
    const envelope=(q,keyId='session')=>{
      const body=JSON.stringify(q),stamp=String(Math.floor(Date.now()/1000)),nonce=randomBytes(16).toString('hex');
      const sig=createHmac('sha256',keys[keyId]).update(signingText(keyId,'POST',route,stamp,nonce,createHash('sha256').update(body).digest('hex'))).digest('hex');
      return {method:'POST',body,headers:{'content-type':'application/json','x-riwaj-key-id':keyId,'x-riwaj-timestamp':stamp,'x-riwaj-nonce':nonce,'x-riwaj-signature':sig}};
    };
    const request=(q,key)=>mf.dispatchFetch('http://localhost'+route,envelope(q,key));
    const call=async q=>{const r=await request(q);assert.equal(r.status,200);assert.equal(r.headers.get('cache-control'),'no-store');return (await r.json()).data};
    const a=id(),b=id(),created=encrypted(a,1);
    assert.equal((await request({op:'read',id:a},'backend')).status,401);
    assert.equal((await request({op:'create',id:a,ciphertext:'plaintext'})).status,400);
    assert.deepEqual(await call({op:'read',id:a}),{found:false});
    assert.deepEqual(await call({op:'create',id:a,ciphertext:created}),{applied:true,version:1});
    assert.deepEqual(await call({op:'create',id:a,ciphertext:created}),{applied:false});
    const row=await call({op:'read',id:a});assert.equal(row.ciphertext,created);assert.equal(row.version,1);
    const writes=await Promise.all([call({op:'write',id:a,version:1,ciphertext:encrypted(a,2,'x')}),call({op:'write',id:a,version:1,ciphertext:encrypted(a,2,'y')})]);
    assert.equal(writes.filter(x=>x.applied).length,1);
    assert.deepEqual(await call({op:'rotate',id:a,version:1,newId:b,ciphertext:encrypted(b,1)}),{applied:false});
    const targetCipher=encrypted(b,1);
    assert.deepEqual(await call({op:'rotate',id:a,version:2,newId:b,ciphertext:targetCipher}),{applied:true,version:1});
    assert.deepEqual(await call({op:'read',id:a}),{found:false});
    assert.deepEqual(await call({op:'write',id:a,version:2,ciphertext:encrypted(a,3)}),{applied:false});
    assert.deepEqual(await call({op:'create',id:a,ciphertext:created}),{applied:false});
    assert.deepEqual(await call({op:'rotate',id:a,version:2,newId:b,ciphertext:targetCipher}),{applied:false});
    assert.equal((await call({op:'read',id:b})).ciphertext,targetCipher);
    const c=id();await call({op:'create',id:c,ciphertext:encrypted(c,1)});
    // A target collision must roll back old revocation.
    const collision=await request({op:'rotate',id:b,version:1,newId:c,ciphertext:encrypted(c,1)});
    assert.equal(collision.status,503);assert.equal((await call({op:'read',id:b})).found,true);
    assert.deepEqual(await call({op:'revoke',id:b}),{applied:true});
    assert.deepEqual(await call({op:'read',id:b}),{found:false});
    assert.deepEqual(await call({op:'write',id:b,version:1,ciphertext:encrypted(b,2)}),{applied:false});
    const future=new Date(Date.now()+7201*1000);
    assert.deepEqual(await sessionOperation(db,{op:'read',id:c},future),{found:false});
    assert.deepEqual(await sessionOperation(db,{op:'write',id:c,version:1,ciphertext:encrypted(c,2)},future),{applied:false});
    assert.deepEqual(await call({op:'create',id:c,ciphertext:encrypted(c,1)}),{applied:false});
    const stored=(await db.prepare('SELECT * FROM d1_qa_sessions WHERE id=?').bind(a).first());
    assert.equal(stored.ciphertext,null);assert.equal(stored.revoked,1);
    await db.prepare('DROP TABLE d1_qa_sessions').run();
    const unavailable=await request({op:'read',id:c});assert.equal(unavailable.status,503);
    assert.deepEqual(await unavailable.json(),{code:'operation_unavailable_or_unconfirmed'});
  }finally{await mf.dispose();}
});
