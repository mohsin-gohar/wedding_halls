import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createHmac, createHash, randomBytes } from 'node:crypto';
import { loadSnapshot, compile } from './schema-compiler.mjs';
import { installBridgeNonceTable, signingText } from './bridge-worker.mjs';
import { installReservationRequestTable } from './booking-domain.mjs';
import { installPaymentRequestTable } from './payment-domain.mjs';
import { installHoldExpiryEventTable } from './hold-expiry-domain.mjs';

test('private Worker validates signed envelope and calls full-schema domain service safely',async()=>{
  // Random synthetic keys are generated in memory, unrelated to actual accounts.
  const backend=randomBytes(32),scheduler=randomBytes(32);
  const names=['bridge-worker.mjs','booking-domain.mjs','financial-projection.mjs','payment-domain.mjs','hold-expiry-domain.mjs'];
  const modules=Object.fromEntries(await Promise.all(names.map(async name=>[name,{type:'esm',contents:await readFile(new URL(name,import.meta.url),'utf8')}])));
  const val=value=>({type:'text',value});
  const mf=new Miniflare({workers:[{config:{
    name:'riwaj-d1-bridge',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'bridge-worker.mjs',modules},
    env:{DB:{type:'d1',id:'ae91db5e-1a2a-4b3f-9b12-5024d2027007'},
      RIWAJ_BRIDGE_MODE:val('local-qa'),RIWAJ_BILLING_ENABLED:val('false'),RIWAJ_KITCHEN_ENABLED:val('false'),
      RIWAJ_BACKEND_KEY_HEX:val(backend.toString('hex')),RIWAJ_SCHEDULER_KEY_HEX:val(scheduler.toString('hex'))},
  }}],cf:false,enableDevRegistry:false,host:'127.0.0.1'});
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));
    await installReservationRequestTable(db);
    await installPaymentRequestTable(db);
    await installHoldExpiryEventTable(db);
    await installBridgeNonceTable(db);
    await db.batch([
      db.prepare("INSERT INTO tenants(id,name,slug,subscription_status,verification_status,timezone,is_active) VALUES('ta','A','a','ACTIVE','APPROVED','Asia/Karachi',1),('tb','B','b','ACTIVE','APPROVED','Asia/Karachi',1)"),
      db.prepare("INSERT INTO venues(id,tenant_id,name,slug) VALUES('va','ta','A','va'),('vb','tb','B','vb')"),
      db.prepare("INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,max_capacity,listing_status) VALUES('ha','ta','va','A','ha',100000,100,'LISTED'),('hb','tb','vb','B','hb',100000,100,'LISTED')"),
      db.prepare("INSERT INTO users(id,tenant_id,name,email,password,role,status) VALUES(101,'ta','Staff A','staff-a@example.test','non-auth-test','ROLE_FRONT_DESK','ACTIVE')"),
    ]);
    const reserve='/internal/v1/reservations',cash='/internal/v1/cash-payments',expiry='/internal/v1/expire-holds';
    const date=new Date(Date.now()+3*86400000).toISOString().slice(0,10);
    const reservation={actor:{kind:'FRONT_DESK',userId:101,tenantId:'ta',scope:'staff-session-a',canCreateBookings:true},
      pricing:{approved:true,perHead:'0.00',tax:'0.00',discount:'0.00'},
      command:{requestKey:'booking-qa',hallId:'ha',eventDate:date,slot:'EVENING',guestCount:20,customerName:'Synthetic Host',
        customerPhone:'03000000000',eventType:'Barat',cashReceived:'100.25',transactionReference:'FIRST-QA'}};
    function envelope(path,payload,opts={}){
      const body=typeof payload==='string'?payload:JSON.stringify(payload);
      const timestamp=String(opts.timestamp??Math.floor(Date.now()/1000));
      const nonce=opts.nonce??randomBytes(16).toString('hex'), keyId=opts.keyId??'backend',key=opts.key??backend;
      const signature=createHmac('sha256',key).update(signingText(keyId,'POST',path,timestamp,nonce,createHash('sha256').update(body).digest('hex'))).digest('hex');
      return {body,headers:{'Content-Type':'application/json','X-Riwaj-Key-Id':keyId,'X-Riwaj-Timestamp':timestamp,'X-Riwaj-Nonce':nonce,'X-Riwaj-Signature':signature}};
    }
    const send=async(path,env)=>mf.dispatchFetch('http://localhost'+path,{method:'POST',...env});
    const count=async(table)=>(await db.prepare('SELECT COUNT(*) n FROM '+table).first()).n;

    assert.equal((await send(reserve,{body:JSON.stringify(reservation),headers:{'Content-Type':'application/json'}})).status,401);
    assert.equal((await send(reserve,envelope(reserve,reservation,{key:randomBytes(32)}))).status,401);
    const tampered=envelope(reserve,reservation);
    tampered.body=JSON.stringify({...reservation,command:{...reservation.command,cashReceived:'900.00'}});
    assert.equal((await send(reserve,tampered)).status,401);
    assert.equal((await send(reserve,envelope(reserve,reservation,{timestamp:Math.floor(Date.now()/1000)-120}))).status,401);
    assert.equal((await send(reserve,envelope(reserve,reservation,{timestamp:Math.floor(Date.now()/1000)+120}))).status,401);
    assert.equal((await send(cash,envelope(reserve,reservation))).status,401); // path binding
    assert.equal((await send('/internal/v1/sql',envelope('/internal/v1/sql',{sql:'SELECT 1'}))).status,404);
    assert.equal((await send(reserve+'?override=admin',envelope(reserve,reservation))).status,404);
    const nonJSON=envelope(reserve,reservation);nonJSON.headers['Content-Type']='text/plain';
    assert.equal((await send(reserve,nonJSON)).status,415);
    assert.equal((await send(reserve,envelope(reserve,{...reservation,sql:'SELECT 1'}))).status,400);
    assert.equal((await send(reserve,envelope(reserve,'x'.repeat(17000)))).status,413);
    assert.equal(await count('d1_bridge_nonces'),0);
    assert.equal(await count('bookings'),0);

    const cross={...reservation,command:{...reservation.command,hallId:'hb',requestKey:'foreign-hall'}};
    const denied=await send(reserve,envelope(reserve,cross));
    assert.equal(denied.status,503);
    assert.deepEqual(await denied.json(),{code:'operation_unavailable_or_unconfirmed'});
    assert.equal(await count('bookings'),0);

    const firstEnvelope=envelope(reserve,reservation);
    const first=await send(reserve,firstEnvelope);
    assert.equal(first.status,200);
    assert.equal(first.headers.get('cache-control'),'no-store');
    const booking=(await first.json()).data;
    assert.equal(booking.status,'CONFIRMED');
    assert.equal(await count('bookings'),1);
    assert.equal(await count('payments'),1);
    assert.equal((await send(reserve,firstEnvelope)).status,409);
    const retry=await send(reserve,envelope(reserve,reservation));
    assert.equal((await retry.json()).data.id,booking.id);
    assert.equal(await count('bookings'),1);

    const payment={actor:{kind:'FRONT_DESK',userId:101,tenantId:'ta',scope:'staff-session-a',canRecordPayments:true},
      command:{bookingId:booking.id,requestKey:'cash-qa',amount:'25.01',paymentType:'SECOND_INSTALLMENT',paymentMethod:'CASH',transactionReference:'SECOND-QA'}};
    const recorded=await send(cash,envelope(cash,payment));
    assert.equal(recorded.status,200);
    const receipt=(await recorded.json()).data;
    assert.equal(receipt.amount,'25.01');
    const concurrent=await Promise.all([send(cash,envelope(cash,payment)),send(cash,envelope(cash,payment))]);
    for(const r of concurrent)assert.equal((await r.json()).data.id,receipt.id);
    assert.equal(await count('payments'),2);
    assert.equal((await db.prepare('SELECT advance_paid FROM bookings WHERE id=?').bind(booking.id).first()).advance_paid,12526);

    // The web backend key cannot invoke the scheduler; its independent key can.
    assert.equal((await send(expiry,envelope(expiry,{limit:100}))).status,401);
    const sch=await send(expiry,envelope(expiry,{limit:100},{keyId:'scheduler',key:scheduler}));
    assert.equal(sch.status,200);
    assert.equal((await sch.json()).data.cancelled,0);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length,0);
  }finally{await mf.dispose();}
});

test('shared PHP/Worker HMAC protocol vector is byte-identical',()=>{
  const hash=createHash('sha256').update('{"limit":10}').digest('hex');
  const signed=createHmac('sha256',Buffer.from('11'.repeat(32),'hex'))
    .update(signingText('scheduler','POST','/internal/v1/expire-holds','1798910000','22'.repeat(16),hash)).digest('hex');
  assert.equal(signed,'9591e9ce9af1ccbd0bc2b17df786346b39e69177118df81d87143423eb1cf3af');
});
