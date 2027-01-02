import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnapshot, compile } from './schema-compiler.mjs';
import { createReservation, installReservationRequestTable } from './booking-domain.mjs';
import { recordCashPayment, installPaymentRequestTable } from './payment-domain.mjs';

const makeMF=()=>new Miniflare({
  workers:[{config:{name:'riwaj-d1-payment-domain',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'index.js',modules:{'index.js':{type:'esm',contents:'export default {fetch(){return new Response("local QA only",{status:404})}}'}}},
    env:{DB:{type:'d1',id:'ae91db5e-1a2a-4b3f-9b12-5024d2027005'}}}}],
  cf:false,enableDevRegistry:false,host:'127.0.0.1',
});
const now=new Date('2027-01-02T10:00:00Z');
const ctx=(actor={kind:'FRONT_DESK',userId:101,tenantId:'ta',scope:'staff-session-a',canCreateBookings:true,canRecordPayments:true})=>({
  actor,billingEnabled:false,kitchenEnabled:false,appTimezone:'UTC',now,
  pricing:{approved:true,perHead:'0.00',tax:'0.00',discount:'0.00'},
});
const reserve=(key,date,cash='0.00',ref=null)=>({requestKey:key,hallId:'ha',eventDate:date,slot:'EVENING',guestCount:20,
  customerName:'Synthetic Host',customerPhone:'03000000000',eventType:'Barat',cashReceived:cash,transactionReference:ref});
const pay=(key,bookingId,amount,extra={})=>({requestKey:key,bookingId,amount,paymentType:'SECOND_INSTALLMENT',paymentMethod:'CASH',transactionReference:null,...extra});

test('D1 subsequent cash writes serialize balance, receipt, audit, and replay',async()=>{
  const mf=makeMF();
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));
    await installReservationRequestTable(db);
    await installPaymentRequestTable(db);
    await db.batch([
      db.prepare("INSERT INTO tenants(id,name,slug,subscription_status,verification_status,timezone,is_active) VALUES('ta','A','a','ACTIVE','APPROVED','Asia/Karachi',1),('tb','B','b','ACTIVE','APPROVED','Asia/Karachi',1)"),
      db.prepare("INSERT INTO venues(id,tenant_id,name,slug) VALUES('va','ta','A','va'),('vb','tb','B','vb')"),
      db.prepare("INSERT INTO halls(id,tenant_id,venue_id,name,slug,base_rent,max_capacity,listing_status) VALUES('ha','ta','va','A','ha',100000,100,'LISTED')"),
      db.prepare("INSERT INTO users(id,tenant_id,name,email,password,role,status) VALUES(101,'ta','Staff A','staff-a@example.test','non-auth-test','ROLE_FRONT_DESK','ACTIVE'),(102,'tb','Staff B','staff-b@example.test','non-auth-test','ROLE_FRONT_DESK','ACTIVE'),(103,NULL,'Client','client@example.test','non-auth-test','ROLE_CUSTOMER','ACTIVE')"),
    ]);
    const count=async table=>(await db.prepare('SELECT COUNT(*) n FROM '+table).first()).n;
    const balance=async id=>await db.prepare('SELECT status,grand_total,advance_paid,balance_due FROM bookings WHERE id=?').bind(id).first();
    const one=await createReservation(db,reserve('one','2027-01-03','100.25','INITIAL-1'),ctx());
    const two=await createReservation(db,reserve('two','2027-01-04'),ctx());
    const guest=await createReservation(db,reserve('guest','2027-01-05'),ctx({kind:'GUEST',scope:'guest'}));
    assert.equal(one.status,'CONFIRMED');
    assert.deepEqual(await balance(one.id),{status:'CONFIRMED',grand_total:100000,advance_paid:10025,balance_due:89975});
    assert.equal(await count('payments'),1);
    assert.equal(await count('audit_logs'),0);

    // Legacy receipt with matching booking/type/amount replays without a new
    // payment or audit event; a different booking or amount cannot reuse it.
    const initialReplay=await recordCashPayment(db,pay('initial-replay',one.id,'100.25',{paymentType:'TOKEN_ADVANCE',transactionReference:' INITIAL-1 '}),ctx());
    assert.equal(initialReplay.replayed,true);
    assert.equal(await count('payments'),1);
    assert.equal(await count('audit_logs'),0);
    await assert.rejects(recordCashPayment(db,pay('legacy-mismatch',one.id,'100.26',{paymentType:'TOKEN_ADVANCE',transactionReference:'INITIAL-1'}),ctx()),/already used/);
    await assert.rejects(recordCashPayment(db,pay('legacy-cross',two.id,'100.25',{paymentType:'TOKEN_ADVANCE',transactionReference:'INITIAL-1'}),ctx()),/already used/);

    const wrongActor=ctx({kind:'FRONT_DESK',userId:102,tenantId:'tb',scope:'staff-b',canRecordPayments:true});
    await assert.rejects(recordCashPayment(db,pay('foreign',one.id,'1.00'),wrongActor),/unavailable/);
    await assert.rejects(recordCashPayment(db,pay('customer',one.id,'1.00'),ctx({kind:'CUSTOMER',userId:103,scope:'customer'})),/authorization/);
    await assert.rejects(recordCashPayment(db,pay('inquiry',guest.id,'1.00'),ctx()),/unavailable/);
    for(const bad of ['0.00','-1.00','0.001','100000000.01','not-money']){
      await assert.rejects(recordCashPayment(db,pay('bad-'+bad,one.id,bad),ctx()));
    }
    await assert.rejects(recordCashPayment(db,pay('refund',one.id,'1.00',{paymentType:'REFUND'}),ctx()),/unsupported/i);
    await assert.rejects(recordCashPayment(db,pay('online',one.id,'1.00',{paymentMethod:'ONLINE'}),ctx()),/unsupported/i);
    assert.equal(await count('payments'),1);

    // Two concurrent requests would overpay together. One wins, the other
    // rolls back. Exact cents persist, including ledger/audit.
    const requests=[pay('race1',one.id,'500.10',{transactionReference:'VOUCHER-A'}),pay('race2',one.id,'500.10',{transactionReference:'VOUCHER-B'})];
    const attempts=await Promise.allSettled(requests.map(c=>recordCashPayment(db,c,ctx())));
    assert.equal(attempts.filter(x=>x.status==='fulfilled').length,1);
    assert.equal(attempts.filter(x=>x.status==='rejected').length,1);
    const winnerIndex=attempts.findIndex(x=>x.status==='fulfilled');
    const winner=attempts[winnerIndex].value;
    assert.deepEqual(await balance(one.id),{status:'CONFIRMED',grand_total:100000,advance_paid:60035,balance_due:39965});
    assert.equal(await count('payments'),2);
    assert.equal(await count('audit_logs'),1);
    const audit=await db.prepare('SELECT action,user_id,entity_id FROM audit_logs').first();
    assert.deepEqual(audit,{action:'payments.record',user_id:101,entity_id:winner.id});

    assert.equal((await recordCashPayment(db,requests[winnerIndex],ctx())).id,winner.id);
    const alias=await recordCashPayment(db,{...requests[winnerIndex],requestKey:'alias'},ctx());
    assert.equal(alias.id,winner.id);
    assert.equal(alias.replayed,true);
    await assert.rejects(recordCashPayment(db,{...requests[winnerIndex],requestKey:'alias',amount:'1.00'},ctx()),/key conflict/);
    assert.equal(await count('payments'),2);
    assert.equal(await count('audit_logs'),1);
    await assert.rejects(recordCashPayment(db,pay('dup-on-two',two.id,'500.10',{transactionReference:requests[winnerIndex].transactionReference}),ctx()),/already used/);
    assert.deepEqual(await balance(two.id),{status:'CONFIRMED',grand_total:100000,advance_paid:0,balance_due:100000});

    // A database audit failure must roll back the payment AND balance changes.
    await db.prepare("CREATE TRIGGER qa_fail_payment_audit BEFORE INSERT ON audit_logs WHEN NEW.action='payments.record' BEGIN SELECT RAISE(ABORT,'synthetic audit failure'); END").run();
    await assert.rejects(recordCashPayment(db,pay('audit-failure',one.id,'1.00'),ctx()),/unavailable/);
    assert.equal(await count('payments'),2);
    assert.deepEqual(await balance(one.id),{status:'CONFIRMED',grand_total:100000,advance_paid:60035,balance_due:39965});
    await db.prepare('DROP TRIGGER qa_fail_payment_audit').run();

    // A safe replay with no voucher still depends on mandatory opaque request key.
    const noVoucher=pay('no-voucher-concurrent',one.id,'50.01');
    const retries=await Promise.all([recordCashPayment(db,noVoucher,ctx()),recordCashPayment(db,noVoucher,ctx())]);
    assert.equal(retries[0].id,retries[1].id);
    assert.equal(retries.filter(x=>x.replayed).length,1);
    assert.deepEqual(await balance(one.id),{status:'CONFIRMED',grand_total:100000,advance_paid:65036,balance_due:34964});
    assert.equal(await count('payments'),3);
    assert.equal(await count('audit_logs'),2);
    await db.prepare("UPDATE users SET status='SUSPENDED' WHERE id=101").run();
    await assert.rejects(recordCashPayment(db,noVoucher,ctx()),/principal/);
    await db.prepare("UPDATE users SET status='ACTIVE' WHERE id=101").run();

    // Final settlement exactly fills the remaining balance without commission changes.
    const final=await recordCashPayment(db,pay('final',one.id,'349.64',{paymentType:'FINAL_SETTLEMENT',transactionReference:'FINAL-ONE'}),ctx());
    assert.equal(final.amount,'349.64');
    assert.deepEqual(await balance(one.id),{status:'CONFIRMED',grand_total:100000,advance_paid:100000,balance_due:0});
    await assert.rejects(recordCashPayment(db,pay('after-full',one.id,'0.01'),ctx()),/unavailable/);

    // An inconsistent historical summary is a blocker, not silently reconciled.
    await db.prepare("UPDATE bookings SET advance_paid=100,balance_due=99900 WHERE id=?").bind(two.id).run();
    await assert.rejects(recordCashPayment(db,pay('drift',two.id,'1.00'),ctx()),/unavailable/);
    assert.deepEqual(await balance(two.id),{status:'CONFIRMED',grand_total:100000,advance_paid:100,balance_due:99900});
    await db.prepare("UPDATE bookings SET advance_paid=0,balance_due=100000,status='CANCELLED' WHERE id=?").bind(two.id).run();
    await assert.rejects(recordCashPayment(db,pay('cancelled',two.id,'1.00'),ctx()),/unavailable/);

    assert.equal(await count('payments'),4);
    assert.equal(await count('audit_logs'),3);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length,0);
  }finally{await mf.dispose();}
});
