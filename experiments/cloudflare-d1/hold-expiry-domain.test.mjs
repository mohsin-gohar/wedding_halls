import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnapshot, compile } from './schema-compiler.mjs';
import { expireHolds, installHoldExpiryEventTable } from './hold-expiry-domain.mjs';

test('expired holds cancel once with audit and preserve financial amounts',async()=>{
  const mf=new Miniflare({
    workers:[{config:{name:'riwaj-d1-hold-expiry',compatibilityDate:'2026-12-17',
      manifest:{mainModule:'index.js',modules:{'index.js':{type:'esm',contents:'export default {fetch(){return new Response("local QA only",{status:404})}}'}}},
      env:{DB:{type:'d1',id:'ae91db5e-1a2a-4b3f-9b12-5024d2027006'}}}}],
    cf:false,enableDevRegistry:false,host:'127.0.0.1',
  });
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(await loadSnapshot()).statements.map(s=>db.prepare(s)));
    await installHoldExpiryEventTable(db);
    await db.batch([
      db.prepare("INSERT INTO tenants(id,name,slug) VALUES('ta','A','a')"),
      db.prepare("INSERT INTO venues(id,tenant_id,name,slug) VALUES('va','ta','A','va')"),
      db.prepare("INSERT INTO halls(id,tenant_id,venue_id,name,slug) VALUES('ha','ta','va','A','ha')"),
      db.prepare(`INSERT INTO bookings(id,tenant_id,hall_id,booking_reference,customer_name,customer_phone,event_date,slot_type,status,hold_expires_at,notes,grand_total,advance_paid,balance_due)
       VALUES ('expired','ta','ha','RG-EXPIRED','Synthetic','0000000','2027-01-04','EVENING','HOLD','2027-01-02 10:00:00','Original',100000,25000,75000),
       ('future','ta','ha','RG-FUTURE','Synthetic','0000000','2027-01-05','EVENING','HOLD','2027-01-03 10:00:00',NULL,0,0,0),
       ('indefinite','ta','ha','RG-INDEFINITE','Synthetic','0000000','2027-01-06','EVENING','HOLD',NULL,NULL,0,0,0),
       ('confirmed','ta','ha','RG-CONFIRMED','Synthetic','0000000','2027-01-07','EVENING','CONFIRMED','2027-01-01 10:00:00',NULL,0,0,0)`),
      db.prepare("INSERT INTO payments(id,tenant_id,booking_id,amount,payment_type,payment_method,receipt_no) VALUES('p1','ta','expired',25000,'TOKEN_ADVANCE','CASH','REC-1')"),
    ]);
    const trusted={schedulerAuthorized:true,appTimezone:'UTC',now:new Date('2027-01-02T10:00:00Z')};
    await assert.rejects(expireHolds(db,{...trusted,schedulerAuthorized:false}),/context/);
    // Suppress the UPDATE in a synthetic fault; the audit must roll back too.
    await db.prepare("CREATE TRIGGER qa_skip_hold BEFORE UPDATE ON bookings WHEN OLD.id='expired' BEGIN SELECT RAISE(IGNORE); END").run();
    await assert.rejects(expireHolds(db,trusted));
    assert.equal((await db.prepare('SELECT COUNT(*) n FROM audit_logs').first()).n,0);
    assert.equal((await db.prepare("SELECT status FROM bookings WHERE id='expired'").first()).status,'HOLD');
    await db.prepare('DROP TRIGGER qa_skip_hold').run();
    const results=await Promise.all([expireHolds(db,trusted),expireHolds(db,trusted)]);
    assert.equal(results.reduce((a,b)=>a+b),1);
    const row=await db.prepare("SELECT status,notes,hold_expires_at,grand_total,advance_paid,balance_due FROM bookings WHERE id='expired'").first();
    assert.deepEqual(row,{status:'CANCELLED',notes:'Original\nHold expired automatically at 2027-01-02 10:00:00.',hold_expires_at:'2027-01-02 10:00:00',grand_total:100000,advance_paid:25000,balance_due:75000});
    assert.equal((await db.prepare("SELECT COUNT(*) n FROM bookings WHERE status='HOLD'").first()).n,2);
    assert.equal((await db.prepare("SELECT status FROM bookings WHERE id='confirmed'").first()).status,'CONFIRMED');
    assert.equal((await db.prepare("SELECT COUNT(*) n FROM payments WHERE booking_id='expired' AND amount=25000").first()).n,1);
    assert.equal((await db.prepare("SELECT COUNT(*) n FROM audit_logs WHERE action='BOOKING_HOLD_EXPIRED'").first()).n,1);
    assert.equal(await expireHolds(db,trusted),0);
    assert.equal((await db.prepare('SELECT COUNT(*) n FROM d1_hold_expiry_events').first()).n,1);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length,0);
  }finally{await mf.dispose();}
});
