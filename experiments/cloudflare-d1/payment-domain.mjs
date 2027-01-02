// Local-only subsequent cash-payment service against the full D1 schema.
// No external or online payments, refunds, or production API exposure.
import { exactScaled, exactDecimal } from './financial-projection.mjs';

const TYPES=['TOKEN_ADVANCE','SECOND_INSTALLMENT','FINAL_SETTLEMENT','SECURITY_DEPOSIT'];
const uuid=()=>crypto.randomUUID();
const digest=async value=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(value))))).map(x=>x.toString(16).padStart(2,'0')).join('');
function required(value,max) {
  if(typeof value!=='string'||value.length<1||value.length>max||value.trim()!==value)throw new Error('Invalid payment input');
  return value;
}
function reference(value) {
  if(value===null||value===undefined)return null;
  if(typeof value!=='string')throw new Error('Invalid reference');
  const normalized=value.trim();
  if(!normalized)return null;
  // Narrow pilot accepts ASCII vouchers only until source Unicode collation parity.
  if(normalized.length>100||!/^[\x20-\x7e]+$/.test(normalized))throw new Error('Unsupported voucher');
  return normalized;
}
function note(value) {
  if(value===null||value===undefined||value==='')return 'Cash received and physically verified at the venue.';
  if(typeof value!=='string'||value.length>1000)throw new Error('Invalid notes');
  return value;
}

export async function installPaymentRequestTable(db) {
  await db.prepare(`CREATE TABLE d1_payment_requests (
    request_key TEXT PRIMARY KEY NOT NULL, fingerprint TEXT NOT NULL, actor_scope TEXT NOT NULL,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    booking_id TEXT NOT NULL REFERENCES bookings(id) ON DELETE RESTRICT,
    payment_id TEXT NOT NULL REFERENCES payments(id) ON DELETE RESTRICT,
    audit_id TEXT REFERENCES audit_logs(id) ON DELETE RESTRICT
  ) STRICT`).run();
}

export async function recordCashPayment(db,cmd,trusted) {
  // Trusted caller must derive these from authenticated server-side policy,
  // NOT JSON supplied by a customer or public Worker route.
  const actor=trusted.actor;
  if(trusted.billingEnabled!==false||trusted.appTimezone!=='UTC'||!actor
      ||actor.kind!=='FRONT_DESK'||actor.canRecordPayments!==true||!Number.isSafeInteger(actor.userId)||actor.userId<1) {
    throw new Error('Unsupported cash authorization or configuration');
  }
  const tenantId=required(actor.tenantId,36);
  const actorScope=await digest([actor.kind,actor.userId,tenantId,required(actor.scope,200)]);
  // Persisted actor checked before any replay; SQL checks it again for writes.
  const current=await db.prepare('SELECT role,status,tenant_id,deleted_at FROM users WHERE id=?').bind(actor.userId).first();
  if(!current||current.role!=='ROLE_FRONT_DESK'||current.status!=='ACTIVE'||current.tenant_id!==tenantId||current.deleted_at!==null)throw new Error('Invalid active principal');
  const key=required(cmd.requestKey,100);
  const bookingId=required(cmd.bookingId,36);
  const type=cmd.paymentType;
  if(!TYPES.includes(type)||cmd.paymentMethod!=='CASH')throw new Error('Unsupported cash payment type or method');
  const amount=exactScaled(cmd.amount,12,2);
  // Same per-payment API ceiling as the source controller, no rounding.
  if(amount<=0||amount>10000000000)throw new Error('Invalid positive cash amount');
  const voucher=reference(cmd.transactionReference);
  const notes=note(cmd.notes);
  if(!(trusted.now instanceof Date)||!Number.isFinite(+trusted.now))throw new Error('Invalid server clock');
  const stamp=trusted.now.toISOString().slice(0,19).replace('T',' ');
  const fingerprint=await digest([bookingId,type,amount,voucher,notes]);
  const scopeSQL=`EXISTS(SELECT 1 FROM users u WHERE u.id=? AND u.tenant_id=? AND u.role COLLATE BINARY='ROLE_FRONT_DESK' AND u.status COLLATE BINARY='ACTIVE' AND u.deleted_at IS NULL)`;
  function result(row,replayed){return {id:row.id,receipt:row.receipt_no,bookingId:row.booking_id,amount:exactDecimal(row.amount,2),type:row.payment_type,replayed};}
  async function findRequest(){
    const row=await db.prepare(`SELECT r.fingerprint,r.actor_scope,p.id,p.receipt_no,p.booking_id,p.amount,p.payment_type
      FROM d1_payment_requests r JOIN payments p ON p.id=r.payment_id AND p.tenant_id=r.tenant_id AND p.booking_id=r.booking_id
      WHERE r.request_key=?`).bind(key).first();
    if(!row)return null;
    if(row.fingerprint!==fingerprint||row.actor_scope!==actorScope)throw new Error('Request key conflict');
    return result(row,true);
  }
  async function priorReference(){
    if(voucher===null)return null;
    const prior=await db.prepare(`SELECT p.id,p.receipt_no,p.booking_id,p.amount,p.payment_type FROM payments p
      WHERE p.tenant_id=? AND p.payment_method='CASH' AND p.transaction_reference=?`).bind(tenantId,voucher).first();
    if(!prior)return null;
    if(prior.booking_id!==bookingId||prior.amount!==amount||prior.payment_type!==type)throw new Error('Cash reference already used');
    // Preserve source reference-idempotency: same booking/type/amount may return
    // a legacy receipt; never append a second ledger/audit row or replace notes.
    // Bind the new request key to it too, without mutating the original receipt.
    try{
      const inserted=await db.prepare(`INSERT INTO d1_payment_requests (request_key,fingerprint,actor_scope,tenant_id,booking_id,payment_id)
        SELECT ?,?,?,p.tenant_id,p.booking_id,p.id FROM payments p
        WHERE p.id=? AND p.tenant_id=? AND p.booking_id=? AND p.payment_method='CASH' AND p.amount=? AND p.payment_type=?
        AND ${scopeSQL}`).bind(key,fingerprint,actorScope,prior.id,tenantId,bookingId,amount,type,actor.userId,tenantId).run();
      if(inserted.meta.changes!==1)throw new Error('Reference replay not authorized');
    }catch(e){
      const existing=await findRequest();
      if(existing)return existing;
      throw new Error('Reference replay not available',{cause:e});
    }
    return result(prior,true);
  }
  const replay=await findRequest();
  if(replay)return replay;
  const prior=await priorReference();
  if(prior)return prior;

  const id=uuid(),receipt='RG-R-'+uuid(),auditId=uuid();
  // Never modify a booking that has unknown/corrupt financial history.
  // Recorded amounts are integer minor units; check both balance and actual net
  // receipt history. Restrict this pilot to confirmed PKR, zero commission
  // snapshots. Other statuses/refunds with financial obligations require review.
  const net=`(SELECT COALESCE(SUM(CASE WHEN payment_type='REFUND' THEN -amount ELSE amount END),0)
    FROM payments p WHERE p.booking_id=b.id AND p.tenant_id=b.tenant_id)`;
  const insertPay=db.prepare(`INSERT INTO payments(id,tenant_id,booking_id,amount,payment_type,payment_method,receipt_no,transaction_reference,received_by_user_id,notes,created_at,updated_at)
    SELECT ?,b.tenant_id,b.id,?,?,'CASH',?,?,?,?,?,?
    FROM bookings b JOIN tenants t ON t.id=b.tenant_id
    WHERE b.id=? AND b.tenant_id=? AND b.status COLLATE BINARY='CONFIRMED' AND t.currency COLLATE BINARY='PKR'
    AND b.grand_total>=0 AND b.advance_paid>=0 AND b.advance_paid<=b.grand_total
    AND b.balance_due=b.grand_total-b.advance_paid AND b.balance_due>=?
    AND b.commission_amount=0 AND b.commission_rate=0 AND b.commission_reversed_amount=0 AND b.commission_accrued_at IS NULL
    AND b.advance_paid=${net}
    AND NOT EXISTS(SELECT 1 FROM payments x WHERE x.booking_id=b.id AND (x.tenant_id<>b.tenant_id OR x.amount<=0))
    AND ${scopeSQL}`).bind(id,amount,type,receipt,voucher,actor.userId,notes,stamp,stamp,bookingId,tenantId,amount,actor.userId,tenantId);
  const update=db.prepare(`UPDATE bookings SET advance_paid=advance_paid+?,balance_due=grand_total-advance_paid-?,updated_at=?
    WHERE id=? AND tenant_id=? AND EXISTS(SELECT 1 FROM payments WHERE id=? AND booking_id=bookings.id AND tenant_id=bookings.tenant_id)`)
    .bind(amount,amount,stamp,bookingId,tenantId,id);
  // Audit insertion depends on fully-updated balance and net ledger. Request
  // record references BOTH the payment and audit, so an omitted guarded write
  // or failed reconciliation makes D1 roll back the entire batch.
  const desc='Recorded '+type+' cash payment of PKR '+exactDecimal(amount,2)+' (receipt '+receipt+').';
  const audit=db.prepare(`INSERT INTO audit_logs(id,tenant_id,user_id,action,entity_type,entity_id,description,created_at,updated_at)
    SELECT ?,b.tenant_id,?,'payments.record','Payment',p.id,?, ?, ?
    FROM bookings b JOIN payments p ON p.booking_id=b.id AND p.tenant_id=b.tenant_id
    WHERE b.id=? AND b.tenant_id=? AND p.id=? AND b.advance_paid=${net} AND b.balance_due=b.grand_total-b.advance_paid`)
    .bind(auditId,actor.userId,desc,stamp,stamp,bookingId,tenantId,id);
  const request=db.prepare('INSERT INTO d1_payment_requests VALUES(?,?,?,?,?,?,?)').bind(key,fingerprint,actorScope,tenantId,bookingId,id,auditId);
  try{
    const writes=await db.batch([insertPay,update,audit,request]);
    if(writes.some(w=>w.meta.changes!==1))throw new Error('Payment mutation incomplete');
    return result({id,receipt_no:receipt,booking_id:bookingId,amount,payment_type:type},false);
  }catch(e){
    const existing=await findRequest();
    if(existing)return existing;
    const canonical=await priorReference();
    if(canonical)return canonical;
    throw new Error('Cash payment unavailable or write failed',{cause:e});
  }
}
