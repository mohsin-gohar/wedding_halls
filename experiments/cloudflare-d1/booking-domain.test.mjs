import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnapshot, compile } from './schema-compiler.mjs';
import { createReservation, installReservationRequestTable, windows, conflicts } from './booking-domain.mjs';

const makeMF=()=>new Miniflare({
  workers:[{config:{name:'riwaj-d1-booking-domain',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'index.js',modules:{'index.js':{type:'esm',contents:'export default {fetch(){return new Response("local QA only",{status:404})}}'}}},
    env:{DB:{type:'d1',id:'ae91db5e-1a2a-4b3f-9b12-5024d2027004'}}}}],
  cf:false,enableDevRegistry:false,host:'127.0.0.1',
});
const today=new Date('2027-01-02T20:00:00Z'); // Jan 3 in Karachi
const trusted=(kind='FRONT_DESK', overrides={})=>({
  billingEnabled:false,kitchenEnabled:false,appTimezone:'UTC',now:today,
  actor: kind==='FRONT_DESK'?{kind,userId:101,tenantId:'ta',scope:'staff-session-a',canCreateBookings:true}
    :kind==='CUSTOMER'?{kind,userId:103,scope:'customer-session-a'}:{kind,scope:'anonymous-session-a'},
  pricing:{approved:true,perHead:kind==='FRONT_DESK'?'100.00':'0.00',tax:'0.00',discount:'0.00'},
  ...overrides,
});
const cmd=(requestKey, overrides={})=>({requestKey,hallId:'ha',eventDate:'2027-01-03',slot:'EVENING',guestCount:20,
  customerName:'Synthetic Host',customerPhone:'03000000000',customerEmail:'synthetic@example.test',eventType:'Barat',
  cashReceived:'0.00',transactionReference:null,...overrides});

test('real-schema booking domain guards concurrency, quota, cash and principal scope',async()=>{
  const mf=makeMF();
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));
    await installReservationRequestTable(db);
    await db.batch([
      db.prepare("INSERT INTO subscription_plans(id,name,slug,max_monthly_bookings) VALUES (1,'QA','qa',-1),(2,'Quota','quota',1)"),
      db.prepare(`INSERT INTO tenants(id,name,slug,subscription_plan_id,subscription_status,verification_status,timezone,is_active,shift_buffer_minutes)
        VALUES('ta','A','a',1,'ACTIVE','APPROVED','Asia/Karachi',1,30),
              ('tb','B','b',1,'ACTIVE','APPROVED','Asia/Karachi',1,0),
              ('tc','C','c',2,'ACTIVE','APPROVED','Asia/Karachi',1,0),
              ('td','D','d',2,'ACTIVE','APPROVED','Asia/Karachi',1,0)`),
      db.prepare("INSERT INTO venues(id,tenant_id,name,slug) VALUES('va','ta','A','va'),('vb','tb','B','vb'),('vc','tc','C','vc'),('vd','td','D','vd')"),
      db.prepare("INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,max_capacity,listing_status) VALUES('ha','ta','va','A','ha',1000000,100,'LISTED'),('hb','tb','vb','B','hb',1000000,100,'LISTED'),('hc','tc','vc','C','hc',1000000,100,'LISTED'),('hd','td','vd','D','hd',1000000,100,'LISTED')"),
      db.prepare("INSERT INTO users(id,tenant_id,name,email,password,role,status) VALUES(101,'ta','Staff A','staff-a@example.test','non-auth-test','ROLE_FRONT_DESK','ACTIVE'),(102,'tb','Staff B','staff-b@example.test','non-auth-test','ROLE_FRONT_DESK','ACTIVE'),(103,NULL,'Client','client@example.test','non-auth-test','ROLE_CUSTOMER','ACTIVE')"),
    ]);
    const count=async table=>(await db.prepare('SELECT COUNT(*) n FROM '+table).first()).n;
    const publicCtx=trusted('GUEST');
    await assert.rejects(createReservation(db,cmd('past',{eventDate:'2027-01-02'}),publicCtx),/past/);
    await assert.rejects(createReservation(db,cmd('cross',{hallId:'hb'}),trusted()),/unavailable/);
    await assert.rejects(createReservation(db,cmd('forged-role'),trusted('FRONT_DESK',{actor:{kind:'FRONT_DESK',userId:103,tenantId:'ta',scope:'forged',canCreateBookings:true}})),/principal/);
    await assert.rejects(createReservation(db,cmd('public-cash',{cashReceived:'1.00'}),publicCtx),/cannot take cash/);
    await assert.rejects(createReservation(db,cmd('overpayment',{cashReceived:'9999999.99'}),trusted()),/overpayment/);
    await assert.rejects(createReservation(db,cmd('invalid-money',{cashReceived:'1.001'}),trusted()));
    assert.equal(await count('bookings'),0);

    const inquiry=await createReservation(db,cmd('public'),publicCtx);
    assert.equal(inquiry.status,'INQUIRY');
    const signed=await createReservation(db,cmd('signed'),trusted('CUSTOMER'));
    assert.equal((await db.prepare('SELECT customer_id FROM bookings WHERE id=?').bind(signed.id).first()).customer_id,103);
    assert.equal(await count('payments'),0);

    const a=cmd('staff-a',{cashReceived:'100.00',transactionReference:'SYNTHVOUCHER'});
    const b=cmd('staff-b',{cashReceived:'100.00',transactionReference:'SYNTHVOUCHER2'});
    const race=await Promise.allSettled([createReservation(db,a,trusted()),createReservation(db,b,trusted())]);
    assert.equal(race.filter(x=>x.status==='fulfilled').length,1);
    assert.equal(race.filter(x=>x.status==='rejected').length,1);
    const winningIndex=race.findIndex(x=>x.status==='fulfilled');
    const winner=race[winningIndex].value, winningCmd=winningIndex===0?a:b;
    assert.equal(winner.status,'CONFIRMED');
    assert.equal(await count('payments'),1);
    const saved=await db.prepare('SELECT advance_paid,grand_total,balance_due FROM bookings WHERE id=?').bind(winner.id).first();
    assert.deepEqual(saved,{advance_paid:10000,grand_total:1200000,balance_due:1190000});
    const payment=await db.prepare('SELECT amount,payment_method,transaction_reference FROM payments WHERE booking_id=?').bind(winner.id).first();
    assert.deepEqual(payment,{amount:10000,payment_method:'CASH',transaction_reference:winningCmd.transactionReference});
    assert.equal((await createReservation(db,winningCmd,trusted())).replayed,true);
    await db.prepare("UPDATE users SET status='SUSPENDED' WHERE id=101").run();
    await assert.rejects(createReservation(db,winningCmd,trusted()),/principal/);
    await db.prepare("UPDATE users SET status='ACTIVE' WHERE id=101").run();
    await assert.rejects(createReservation(db,{...winningCmd,customerName:'A changed request'},trusted()),/key conflict/);
    assert.equal(await count('payments'),1);
    assert.equal(await count('bookings'),3);

    await assert.rejects(createReservation(db,cmd('overlap-night',{slot:'NIGHT'}),trusted()),/unavailable/);
    await assert.rejects(createReservation(db,cmd('overlap-public'),publicCtx),/unavailable/);
    // Duplicate receipt reference on a different available date causes an atomic rollback.
    await assert.rejects(createReservation(db,cmd('voucher-repeat',{eventDate:'2027-01-04',cashReceived:'50.00',transactionReference:winningCmd.transactionReference}),trusted()),/failed/);
    assert.equal(await count('bookings'),3);
    assert.equal(await count('payments'),1);

    const noCash=await createReservation(db,cmd('no-cash',{eventDate:'2027-01-04'}),trusted());
    assert.equal(noCash.status,'CONFIRMED');
    assert.equal(await count('bookings'),4);
    assert.equal(await count('payments'),1);

    // A legacy HOLD blocks, while the earlier inquiries did not.
    await db.prepare("INSERT INTO bookings(id,tenant_id,hall_id,customer_name,customer_phone,event_date,slot_type,status) VALUES('legacy-hold','ta','ha','Synthetic','0000000','2027-01-05','FULL_DAY','HOLD')").run();
    await assert.rejects(createReservation(db,cmd('held',{eventDate:'2027-01-05',slot:'AFTERNOON'}),trusted()),/unavailable/);

    // One monthly slot shared by hall and service bookings is guarded in SQL.
    const q=await Promise.allSettled([
      createReservation(db,cmd('quota-one',{hallId:'hc'}),publicCtx),
      createReservation(db,cmd('quota-two',{hallId:'hc',eventDate:'2027-01-04'}),publicCtx),
    ]);
    assert.equal(q.filter(x=>x.status==='fulfilled').length,1);
    assert.equal(q.filter(x=>x.status==='rejected').length,1);
    await db.prepare("INSERT INTO service_bookings(id,tenant_id,customer_id,booking_reference,event_date,created_at) VALUES('svc-qa','td',103,'SERVICE-1','2027-01-09','2027-01-01 00:00:00')").run();
    await assert.rejects(createReservation(db,cmd('shared-quota',{hallId:'hd'}),publicCtx),/unavailable/);
    await db.prepare("UPDATE tenants SET currency='USD' WHERE id='tb'").run();
    await assert.rejects(createReservation(db,cmd('other-currency',{hallId:'hb'}),publicCtx),/currency/);
    await db.prepare("UPDATE tenants SET currency='PKR' WHERE id='tb'").run();
    await db.prepare("UPDATE halls SET listing_status='WITHDRAWN' WHERE id='hb'").run();
    await assert.rejects(createReservation(db,cmd('withdrawn',{hallId:'hb'}),publicCtx),/unavailable/);
    await db.prepare("UPDATE tenants SET subscription_status='SUSPENDED' WHERE id='ta'").run();
    await assert.rejects(createReservation(db,cmd('suspended',{eventDate:'2027-01-06'}),trusted()),/unavailable/);
    await db.prepare("UPDATE tenants SET subscription_status='ACTIVE' WHERE id='ta'").run();
    const beforePay=await count('payments'),beforeBooking=await count('bookings');
    const retry=cmd('same-request-concurrent',{eventDate:'2027-01-07',cashReceived:'25.00',transactionReference:'SAME-REQUEST'});
    const retries=await Promise.all([createReservation(db,retry,trusted()),createReservation(db,retry,trusted())]);
    assert.equal(retries[0].id,retries[1].id);
    assert.equal(retries.filter(x=>x.replayed).length,1);
    assert.equal(await count('payments'),beforePay+1);
    assert.equal(await count('bookings'),beforeBooking+1);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length,0);
  }finally{await mf.dispose();}
});

test('shift rules port matches named-day FULL_DAY and overnight civil offsets',()=>{
  const def=windows(null);
  assert.equal(conflicts(def,'EVENING','NIGHT',0,0),false);
  assert.equal(conflicts(def,'EVENING','NIGHT',30,0),true);
  assert.equal(conflicts(def,'AFTERNOON','FULL_DAY',0,0),true);
  const early=windows(JSON.stringify({AFTERNOON:{start:'01:00',end:'04:00'}}));
  assert.equal(conflicts(early,'NIGHT','AFTERNOON',0,1),true);
});
