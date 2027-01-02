// Local migration candidate against the full compiled Riwaj schema.
// INTERNAL service only: caller must already authenticate the principal, resolve
// permissions and approved pricing, and supply the server clock/configuration.
// Do not expose this as an HTTP handler or enable on production.
import { exactScaled } from './financial-projection.mjs';

const DEFAULT_WINDOWS = {
  AFTERNOON: { start: '12:00', end: '16:00' },
  EVENING: { start: '18:00', end: '22:00' },
  NIGHT: { start: '22:00', end: '02:00' },
  FULL_DAY: { start: '12:00', end: '02:00' },
};
const SLOTS = Object.keys(DEFAULT_WINDOWS);
const validTime = x => typeof x === 'string' && /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(x);
export function windows(stored) {
  const obj = stored === null ? {} : JSON.parse(stored);
  if (!obj || typeof obj !== 'object') throw new Error('Invalid saved shift policy');
  return Object.fromEntries(SLOTS.map(slot => [slot, {
    start: validTime(obj[slot]?.start) ? obj[slot].start : DEFAULT_WINDOWS[slot].start,
    end: validTime(obj[slot]?.end) ? obj[slot].end : DEFAULT_WINDOWS[slot].end,
  }]));
}
function minutes(t) { const [h,m] = t.split(':').map(Number); return h*60+m; }
function range(w) { const a=minutes(w.start); let b=minutes(w.end); if(b<=a)b+=1440; return [a,b]; }
export function conflicts(policy, requested, existing, buffer, offset) {
  if (!SLOTS.includes(requested) || !SLOTS.includes(existing)) throw new Error('Unknown shift');
  if (offset===0 && (requested===existing || requested==='FULL_DAY' || existing==='FULL_DAY')) return true;
  const [a,b]=range(policy[requested]), [c0,d0]=range(policy[existing]);
  const c=c0+offset*1440, d=d0+offset*1440;
  return b<=c ? c-b<buffer : d<=a ? a-d<buffer : true;
}
const iso = d => d.toISOString().slice(0,10);
const sqlTime = d => d.toISOString().slice(0,19).replace('T',' ');
function day(value) {
  if(typeof value!=='string'||!/^\d{4}-\d\d-\d\d$/.test(value))throw new Error('Invalid event date');
  const d=new Date(value+'T00:00:00Z');
  if(!Number.isFinite(d.getTime())||iso(d)!==value)throw new Error('Invalid event date');
  return d;
}
function civilDate(instant, tz) {
  // Narrow scope: require a valid explicit venue timezone; do not guess.
  const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:tz,year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(instant).map(x=>[x.type,x.value]));
  return parts.year+'-'+parts.month+'-'+parts.day;
}
function conflictKeys(event, slot, stored, buffer) {
  if (!Number.isInteger(buffer)||buffer<0||buffer>65535) throw new Error('Invalid shift buffer');
  const base=day(event), policy=windows(stored), radius=1+Math.ceil(buffer/1440), keys=[];
  for(let offset=-radius;offset<=radius;offset++){
    const d=iso(new Date(+base+offset*86400000));
    for(const other of SLOTS)if(conflicts(policy,slot,other,buffer,offset))keys.push({d,s:other});
  }
  return JSON.stringify(keys);
}
const text=(v,max)=>{if(typeof v!=='string'||v.length===0||v.length>max||v.trim()!==v)throw new Error('Invalid input');return v;};
const optional=(v,max)=>v===null||v===undefined?null:text(v,max);
const amount=(v,precision=12)=>{const n=exactScaled(v,precision,2);if(n<0)throw new Error('Negative money');return n;};
const digest=async obj=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(obj))))).map(b=>b.toString(16).padStart(2,'0')).join('');
const newId=()=>crypto.randomUUID();

export async function installReservationRequestTable(db) {
  // Additive migration required for idempotency; not part of the legacy schema.
  await db.prepare(`CREATE TABLE d1_reservation_requests (
    request_key TEXT PRIMARY KEY NOT NULL, fingerprint TEXT NOT NULL, actor_scope TEXT NOT NULL,
    booking_id TEXT NOT NULL UNIQUE REFERENCES bookings(id) ON DELETE RESTRICT,
    tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT
  ) STRICT`).run();
}

/**
 * Deliberately narrow slice:
 * - public guest / signed-in legacy customer inquiries, or active legacy
 *   FRONT_DESK user with server-verified bookings.create permission;
 * - approved manual rates, no selected package, no add-ons, no hold creation;
 * - free-launch billing and kitchen modules disabled; no external side effects.
 * - actual positive cash records a receipt, zero cash records none.
 */
export async function createReservation(db, cmd, trusted) {
  if (trusted.billingEnabled!==false || trusted.kitchenEnabled!==false || trusted.appTimezone!=='UTC') throw new Error('Unsupported configuration');
  const actor=trusted.actor;
  if (!actor||!['GUEST','CUSTOMER','FRONT_DESK'].includes(actor.kind)) throw new Error('Unsupported principal');
  const staff=actor.kind==='FRONT_DESK';
  const customer=actor.kind==='CUSTOMER';
  if (staff&&actor.canCreateBookings!==true) throw new Error('Booking permission required');
  if ((staff||customer)&&(!Number.isSafeInteger(actor.userId)||actor.userId<1)) throw new Error('Invalid principal');
  if (staff&&typeof actor.tenantId!=='string')throw new Error('Missing tenant scope');
  // Validate the current persisted actor even on an idempotent retry. The
  // trusted permission result is supplied by the future server-side auth bridge.
  if (staff||customer) {
    const current=await db.prepare('SELECT role,status,tenant_id,deleted_at FROM users WHERE id=?').bind(actor.userId).first();
    if(!current||current.status!=='ACTIVE'||current.deleted_at!==null
      ||current.role!==(staff?'ROLE_FRONT_DESK':'ROLE_CUSTOMER')
      ||(staff&&current.tenant_id!==actor.tenantId))throw new Error('Invalid active principal');
  }
  const actorScope=await digest([actor.kind,actor.userId??null,actor.tenantId??null,text(actor.scope,200)]);
  const requestKey=text(cmd.requestKey,100);
  const hallId=text(cmd.hallId,36);
  const eventDate=iso(day(cmd.eventDate));
  const slot=text(cmd.slot,12);
  if(!SLOTS.includes(slot))throw new Error('Unknown shift');
  const guestCount=cmd.guestCount;
  if(!Number.isSafeInteger(guestCount)||guestCount<1||guestCount>4294967295)throw new Error('Invalid guest count');
  const name=text(cmd.customerName,120),phone=text(cmd.customerPhone,50),email=optional(cmd.customerEmail,255);
  const eventType=text(cmd.eventType,50);
  const cash=amount(cmd.cashReceived);
  const voucher=optional(cmd.transactionReference,100);
  if(!staff&&(cash!==0||voucher!==null))throw new Error('Public inquiries cannot take cash');
  if(cash===0&&voucher!==null)throw new Error('Voucher without cash');
  // Approvals are resolved server-side, not taken from the request payload.
  if(!trusted.pricing||trusted.pricing.approved!==true)throw new Error('Approved pricing required');
  const perHead=amount(trusted.pricing.perHead,10);
  const tax=amount(trusted.pricing.tax);
  const discount=amount(trusted.pricing.discount);
  if(!staff&&(perHead!==0||discount!==0))throw new Error('Unsupported public pricing');
  const now=trusted.now;
  if(!(now instanceof Date)||!Number.isFinite(+now))throw new Error('Invalid server clock');
  const stamp=sqlTime(now),grace=sqlTime(new Date(+now-3*86400000)),monthStart=stamp.slice(0,7)+'-01 00:00:00';
  const fingerprint=await digest([hallId,eventDate,slot,guestCount,name,phone,email,eventType,cash,voucher,perHead,tax,discount]);
  const readReplay=async()=>{
    const row=await db.prepare(`SELECT r.fingerprint,r.actor_scope,b.id,b.booking_reference,b.status
      FROM d1_reservation_requests r JOIN bookings b ON b.id=r.booking_id AND b.tenant_id=r.tenant_id WHERE r.request_key=?`).bind(requestKey).first();
    if(!row)return null;
    if(row.fingerprint!==fingerprint||row.actor_scope!==actorScope)throw new Error('Request key conflict');
    return {id:row.id,reference:row.booking_reference,status:row.status,replayed:true};
  };
  const replay=await readReplay();
  if(replay)return replay;

  const h=await db.prepare(`SELECT h.tenant_id,h.base_rent,t.shift_windows,t.shift_buffer_minutes,t.timezone,t.currency
    FROM halls h JOIN tenants t ON t.id=h.tenant_id WHERE h.id=?`).bind(hallId).first();
  if(!h||(staff&&h.tenant_id!==actor.tenantId))throw new Error('Venue unavailable');
  if(h.currency!=='PKR')throw new Error('Unsupported booking currency');
  if(!h.timezone||eventDate<civilDate(now,h.timezone))throw new Error('Event date is past or timezone unavailable');
  if(!Number.isSafeInteger(h.base_rent)||h.base_rent<0)throw new Error('Invalid recorded hall rent');
  const subtotal=BigInt(perHead)*BigInt(guestCount)+BigInt(h.base_rent);
  if(BigInt(discount)>subtotal)throw new Error('Discount exceeds subtotal');
  const totalBig=subtotal-BigInt(discount)+BigInt(tax);
  if(totalBig>999999999999n||BigInt(cash)>totalBig)throw new Error('Invalid total or overpayment');
  const total=Number(totalBig);
  const blocked=conflictKeys(eventDate,slot,h.shift_windows,h.shift_buffer_minutes);
  const status=staff?'CONFIRMED':'INQUIRY';

  // Read snapshot and precompute conflict keys, then guard ALL mutable DB
  // eligibility/price/shift policy and conflicting rows in the atomic INSERT.
  // A concurrent domain/config update causes a failed precondition, not a stale write.
  const id=newId(), reference='RG-'+newId();
  const principalGuard=staff
    ? "AND EXISTS(SELECT 1 FROM users u WHERE u.id=? AND u.tenant_id=h.tenant_id AND u.role COLLATE BINARY='ROLE_FRONT_DESK' AND u.status COLLATE BINARY='ACTIVE' AND u.deleted_at IS NULL)"
    : customer
      ? "AND EXISTS(SELECT 1 FROM users u WHERE u.id=? AND u.role COLLATE BINARY='ROLE_CUSTOMER' AND u.status COLLATE BINARY='ACTIVE' AND u.deleted_at IS NULL)"
      : '';
  const sql=`INSERT INTO bookings(id,tenant_id,hall_id,booking_reference,created_by_user_id,customer_id,customer_name,customer_phone,customer_email,event_type,
    event_date,slot_type,guest_count,per_head_rate,hall_rent,addons_total,discount_amount,tax_amount,grand_total,advance_paid,balance_due,
    status,pipeline_stage,commission_rate,commission_amount,commission_reversed_amount,created_at,updated_at)
    SELECT ?,h.tenant_id,h.id,?,?,?,?,?,?,?,?,?,?,?,h.base_rent,0,?,?,?,?,?,?,?,0,0,0,?,?
    FROM halls h JOIN tenants t ON t.id=h.tenant_id
    JOIN venues v ON v.id=h.venue_id AND v.tenant_id=h.tenant_id
    LEFT JOIN subscription_plans p ON p.id=t.subscription_plan_id
    WHERE h.id=? AND h.tenant_id=? AND t.currency COLLATE BINARY='PKR' AND h.is_active=1 AND v.is_active=1 AND t.is_active=1
    AND t.verification_status='APPROVED' AND t.subscription_status IN ('ACTIVE','TRIAL','GRACE_PERIOD')
    AND (t.subscription_expires_at IS NULL OR t.subscription_expires_at>=?)
    AND (t.subscription_expires_at IS NOT NULL OR t.subscription_status<>'TRIAL' OR t.trial_ends_at IS NULL OR t.trial_ends_at>=?)
    AND h.base_rent=? AND t.shift_windows IS ? AND t.shift_buffer_minutes=? AND t.timezone=?
    AND (h.max_capacity=0 OR h.max_capacity>=?)
    AND (t.subscription_plan_id IS NULL OR (p.id IS NOT NULL AND (p.max_monthly_bookings=-1 OR
      (SELECT COUNT(*) FROM bookings WHERE tenant_id=t.id AND created_at>=?) +
      (SELECT COUNT(*) FROM service_bookings WHERE tenant_id=t.id AND created_at>=?) < p.max_monthly_bookings)))
    AND NOT EXISTS (SELECT 1 FROM bookings b JOIN json_each(?) k
      ON b.event_date=json_extract(k.value,'$.d') AND b.slot_type=json_extract(k.value,'$.s')
      WHERE b.hall_id=h.id AND b.status IN ('HOLD','CONFIRMED'))
    ${staff?'':"AND h.listing_status='LISTED'"} ${principalGuard}`;
  const args=[id,reference,actor.userId??null,customer?actor.userId:null,name,phone,email,eventType,eventDate,slot,guestCount,perHead,
    discount,tax,total,cash,total-cash,status,staff?'CONFIRMED':'NEW_INQUIRY',stamp,stamp,hallId,h.tenant_id,grace,stamp,
    h.base_rent,h.shift_windows,h.shift_buffer_minutes,h.timezone,guestCount,monthStart,monthStart,blocked];
  if(staff||customer)args.push(actor.userId);
  const batch=[db.prepare(sql).bind(...args)];
  if(cash>0)batch.push(db.prepare(`INSERT INTO payments(id,tenant_id,booking_id,amount,payment_type,payment_method,receipt_no,
    transaction_reference,received_by_user_id,notes,created_at,updated_at) VALUES(?,?,?,?, 'TOKEN_ADVANCE','CASH',?,?,?,'Cash advance at front desk',?,?)`)
    .bind(newId(),h.tenant_id,id,cash,'RG-R-'+newId(),voucher,actor.userId,stamp,stamp));
  // A zero-row guarded INSERT MUST abort the batch; the dependent FK below
  // turns it into a failure even for a zero-cash inquiry. No partial receipt.
  batch.push(db.prepare('INSERT INTO d1_reservation_requests VALUES(?,?,?,?,?)').bind(requestKey,fingerprint,actorScope,id,h.tenant_id));
  try{
    const results=await db.batch(batch);
    if(results[0].meta.changes!==1)throw new Error('Missing reservation write');
    return {id,reference,status,replayed:false};
  }catch(e){
    const existing=await readReplay();
    if(existing)return existing;
    throw new Error('Reservation unavailable or write failed', {cause:e});
  }
}
