// Guest hall inquiry only; actual listing, attribution and audit schema.
// Trusted local PHP sends normalized session attribution and an opaque scope.
const uuid=v=>typeof v==='string'&&/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/.test(v);
const hex=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const str=(v,min,max)=>typeof v==='string'&&[...v].length>=min&&[...v].length<=max&&!v.includes('\0');
const fields={source:80,referral_code:32,utm_source:150,utm_medium:150,utm_campaign:150,utm_term:150,utm_content:150,landing_page:2048,referrer:2048};
const nullable=(v,max)=>v===null||str(v,0,max);
const shape=(v,keys)=>v&&typeof v==='object'&&!Array.isArray(v)&&Object.keys(v).length===keys.length&&keys.every(k=>Object.hasOwn(v,k));
const touch=v=>v&&typeof v==='object'&&!Array.isArray(v)&&Object.entries(v).every(([k,x])=>Object.hasOwn(fields,k)&&nullable(x,fields[k]));
const stamp=d=>d.toISOString().slice(0,19).replace('T',' ');
function timestamp(v){
  if(v===null)return true;
  if(typeof v!=='string'||!/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(v))return false;
  const d=new Date(v.replace(' ','T')+'Z');return Number.isFinite(+d)&&stamp(d)===v;
}
export function validateInquiry(q){
  if(!shape(q,['requestKey','scope','hallId','tenantId','name','phone','email','message','ip','attribution'])
    ||!uuid(q.requestKey)||!hex(q.scope)||!uuid(q.hallId)||!uuid(q.tenantId)
    ||!str(q.name,2,120)||!str(q.phone,7,30)||!str(q.message,10,1000)
    ||!(q.email===null||(str(q.email,3,160)&&/^[^\s@]+@[^\s@]+\.test$/i.test(q.email)))
    // Testing only: loopback IP and reserved synthetic email domain.
    ||!['127.0.0.1','::1'].includes(q.ip))return false;
  const a=q.attribution;
  return shape(a,[...Object.keys(fields),'first_touch','last_touch','first_touched_at','last_touched_at'])
    &&Object.entries(fields).every(([k,max])=>nullable(a[k],max))
    &&(a.referral_code===null||/^[A-Z0-9-]{4,32}$/.test(a.referral_code))
    &&touch(a.first_touch)&&touch(a.last_touch)&&timestamp(a.first_touched_at)&&timestamp(a.last_touched_at);
}
export async function installListingInquiryRequestTable(db){
  await db.prepare(`CREATE TABLE d1_listing_inquiry_requests(
    request_key TEXT PRIMARY KEY, scope TEXT NOT NULL, fingerprint TEXT NOT NULL,
    inquiry_id TEXT NOT NULL UNIQUE REFERENCES listing_inquiries(id) ON DELETE RESTRICT,
    attribution_id TEXT NOT NULL UNIQUE REFERENCES lead_attributions(id) ON DELETE RESTRICT,
    audit_id TEXT NOT NULL UNIQUE REFERENCES audit_logs(id) ON DELETE RESTRICT
  ) STRICT`).run();
}
const digest=async obj=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(obj))))).map(b=>b.toString(16).padStart(2,'0')).join('');
export async function submitListingInquiry(db,q,now){
  if(!validateInquiry(q)||!(now instanceof Date)||!Number.isFinite(+now))throw new Error('unsupported inquiry');
  const a=q.attribution,nowStamp=stamp(now),grace=stamp(new Date(+now-3*86400000));
  const fingerprint=await digest([q.hallId,q.tenantId,q.name,q.phone,q.email,q.message,q.ip,
    ...Object.keys(fields).map(k=>a[k]),JSON.stringify(a.first_touch),JSON.stringify(a.last_touch),a.first_touched_at,a.last_touched_at]);
  const replay=async()=>{
    const r=await db.prepare('SELECT scope,fingerprint,inquiry_id FROM d1_listing_inquiry_requests WHERE request_key=?').bind(q.requestKey).first();
    if(!r)return null;
    if(r.scope!==q.scope||r.fingerprint!==fingerprint)throw new Error('inquiry conflict');
    return {saved:true,inquiryId:r.inquiry_id,replayed:true};
  };
  const existing=await replay();if(existing)return existing;
  const id=crypto.randomUUID(),attributionId=crypto.randomUUID(),auditId=crypto.randomUUID();
  try{
    await db.batch([
      // Guest direct-link visibility deliberately excludes marketplace opt-in.
      db.prepare(`INSERT INTO listing_inquiries(id,tenant_id,hall_id,name,phone,email,purpose,message,status,created_at,updated_at)
        SELECT ?,h.tenant_id,h.id,?,?,?,'BOOKING',?,'NEW',?,?
        FROM halls h JOIN tenants t ON t.id=h.tenant_id
        JOIN venues v ON v.id=h.venue_id AND v.tenant_id=h.tenant_id
        WHERE h.id=? AND h.tenant_id=? AND h.is_active=1 AND h.listing_status COLLATE BINARY='LISTED'
          AND v.is_active=1 AND t.is_active=1 AND t.verification_status COLLATE BINARY='APPROVED'
          AND t.subscription_status COLLATE BINARY IN ('ACTIVE','TRIAL','GRACE_PERIOD')
          AND (t.subscription_expires_at IS NULL OR t.subscription_expires_at>=?)
          AND (t.subscription_expires_at IS NOT NULL OR t.subscription_status COLLATE BINARY!='TRIAL'
               OR t.trial_ends_at IS NULL OR t.trial_ends_at>=?)`)
        .bind(id,q.name,q.phone,q.email,q.message,nowStamp,nowStamp,q.hallId,q.tenantId,grace,nowStamp),
      db.prepare(`INSERT INTO lead_attributions(id,lead_type,lead_id,user_id,tenant_id,source,referral_code,
        utm_source,utm_medium,utm_campaign,utm_term,utm_content,landing_page,referrer,first_touch,last_touch,
        first_touched_at,last_touched_at,converted_at,created_at,updated_at)
        SELECT ?,'VENDOR_INQUIRY',i.id,NULL,i.tenant_id,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?
        FROM listing_inquiries i WHERE i.id=?`)
        .bind(attributionId,...Object.keys(fields).map(k=>a[k]),JSON.stringify(a.first_touch),JSON.stringify(a.last_touch),
          a.first_touched_at??nowStamp,a.last_touched_at??nowStamp,nowStamp,nowStamp,nowStamp,id),
      db.prepare(`INSERT INTO audit_logs(id,tenant_id,user_id,action,entity_type,entity_id,description,ip_address,created_at,updated_at)
        SELECT ?,i.tenant_id,NULL,'LISTING_INQUIRY','Hall',i.hall_id,'Inquiry for ['||h.name||'] from '||i.name||'.',?,?,?
        FROM listing_inquiries i JOIN halls h ON h.id=i.hall_id AND h.tenant_id=i.tenant_id WHERE i.id=?`)
        .bind(auditId,q.ip,nowStamp,nowStamp,id),
      // All three foreign keys must exist, otherwise abort the whole batch.
      db.prepare('INSERT INTO d1_listing_inquiry_requests VALUES(?,?,?,?,?,?)').bind(q.requestKey,q.scope,fingerprint,id,attributionId,auditId),
    ]);
    return {saved:true,inquiryId:id,replayed:false};
  }catch{
    const concurrent=await replay();if(concurrent)return concurrent;
    throw new Error('inquiry unavailable or unconfirmed');
  }
}
