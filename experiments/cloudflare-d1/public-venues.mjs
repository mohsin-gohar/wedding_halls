// Bounded public-agent search port. Actual compiled schema, not a SQL API.
// QA subset: MariaDB Unicode collation and wildcard semantics are unresolved.
const simple=(v,max)=>typeof v==='string'&&v.length<=max&&/^[A-Za-z0-9 -]*$/.test(v)&&v===v.trim();
export const validateVenueSearch=q=>q&&typeof q==='object'&&!Array.isArray(q)&&Object.keys(q).length===2&&
  Object.hasOwn(q,'query')&&Object.hasOwn(q,'city')&&simple(q.query,100)&&simple(q.city,80);
const stamp=d=>d.toISOString().slice(0,19).replace('T',' ');
const ascii=(v,max)=>typeof v==='string'&&v.length<=max&&/^[\x20-\x7e]*$/.test(v);
const nullableAscii=(v,max)=>v===null||ascii(v,max);
export async function searchPublicVenues(db,q,now){
  if(!validateVenueSearch(q)||!(now instanceof Date)||!Number.isFinite(+now))throw new Error('unsupported search');
  // Both native publicVisible and marketplaceVisible scopes are enforced.
  // Use the same inclusive UTC entitlement boundaries (native grace 3 days).
  // A bounded candidate step fails closed on oversized/unsupported datasets
  // rather than silently truncating the list before applying filters.
  const result=await db.prepare(`SELECT h.name,h.slug,
      CASE WHEN length(h.tagline)<=255 THEN h.tagline END AS tagline,
      CASE WHEN length(h.description)<=4096 THEN h.description END AS summary,
      v.city,h.min_capacity AS minimumCapacity,h.max_capacity AS maximumCapacity,
      (coalesce(length(h.tagline),0)>255 OR coalesce(length(h.description),0)>4096) AS oversized
    FROM halls h JOIN venues v ON v.id=h.venue_id AND v.tenant_id=h.tenant_id
    JOIN tenants t ON t.id=h.tenant_id
    WHERE h.is_active=1 AND h.listing_status COLLATE BINARY='LISTED' AND v.is_active=1
      AND t.is_active=1 AND t.verification_status COLLATE BINARY='APPROVED'
      AND t.subscription_status COLLATE BINARY IN ('ACTIVE','TRIAL','GRACE_PERIOD') AND t.marketplace_visible=1
      AND (t.subscription_expires_at IS NULL OR t.subscription_expires_at>=?)
      AND (t.subscription_expires_at IS NOT NULL OR t.subscription_status COLLATE BINARY!='TRIAL'
        OR t.trial_ends_at IS NULL OR t.trial_ends_at>=?)
    LIMIT 101`).bind(stamp(new Date(+now-3*86400000)),stamp(now)).all();
  const rows=result.results;
  if(!Array.isArray(rows)||rows.length>100)throw new Error('public QA candidate cap');
  const names=new Set();
  for(const r of rows){
    if(r.oversized!==0||!ascii(r.name,255)||!r.name||!simple(r.name,255)||
      typeof r.slug!=='string'||!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(r.slug)||r.slug.length>255||
      !nullableAscii(r.tagline,255)||!nullableAscii(r.summary,4096)||!nullableAscii(r.city,80)||
      !Number.isSafeInteger(r.minimumCapacity)||!Number.isSafeInteger(r.maximumCapacity)||
      r.minimumCapacity<0||r.maximumCapacity<r.minimumCapacity)throw new Error('unsupported public QA row');
    const n=r.name.toLowerCase();if(names.has(n))throw new Error('ambiguous ordering');names.add(n);
  }
  const t=q.query.toLowerCase(),c=q.city.toLowerCase();
  const has=(v,x)=>typeof v==='string'&&v.toLowerCase().includes(x);
  const venues=rows.filter(r=>(!t||[r.name,r.tagline,r.summary].some(v=>has(v,t)))&&(!c||has(r.city,c)))
    .sort((a,b)=>a.name.toLowerCase()<b.name.toLowerCase()?-1:a.name.toLowerCase()>b.name.toLowerCase()?1:0)
    .slice(0,10).map(({oversized,...r})=>r);
  return {count:venues.length,venues};
}
