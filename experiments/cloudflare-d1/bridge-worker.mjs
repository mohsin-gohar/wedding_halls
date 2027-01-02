// Experimental private Worker boundary. No Wrangler deployment configuration,
// production bindings, or public SQL endpoint. The shared key is supplied only
// through a trusted runtime, never via a browser or committed configuration.
import { createReservation } from './booking-domain.mjs';
import { recordCashPayment } from './payment-domain.mjs';
import { expireHolds } from './hold-expiry-domain.mjs';
import { authorizePrincipal, validatePrincipalRequest } from './principal-domain.mjs';
import { sessionOperation, validateSession } from './session-domain.mjs';
import { searchPublicVenues, validateVenueSearch } from './public-venues.mjs';
import { submitListingInquiry, validateInquiry } from './listing-inquiry.mjs';

const ROUTES = new Map([
  ['/internal/v1/authorize-principal', 'backend'],
  ['/internal/v1/public-venues', 'backend'],
  ['/internal/v1/listing-inquiry', 'backend'],
  ['/internal/v1/session', 'session'],
  ['/internal/v1/reservations', 'backend'],
  ['/internal/v1/cash-payments', 'backend'],
  ['/internal/v1/expire-holds', 'scheduler'],
]);
const AUDIENCE='riwaj-d1-local-qa';
const MAX_BYTES=16384;
const WINDOW_SECONDS=60;
const encoder=new TextEncoder();
const hex=bytes=>Array.from(new Uint8Array(bytes)).map(b=>b.toString(16).padStart(2,'0')).join('');
const unhex=s=>Uint8Array.from(s.match(/../g),v=>parseInt(v,16));
const sha256=async b=>hex(await crypto.subtle.digest('SHA-256',b));
export const signingText=(keyId,method,path,timestamp,nonce,bodyHash)=>['riwaj-d1-v1',AUDIENCE,keyId,method,path,timestamp,nonce,bodyHash].join('\n');

export async function installBridgeNonceTable(db) {
  await db.batch([
    db.prepare('CREATE TABLE d1_bridge_nonces(key_id TEXT NOT NULL, nonce TEXT NOT NULL, expires_at INTEGER NOT NULL, PRIMARY KEY(key_id,nonce)) STRICT'),
    db.prepare('CREATE INDEX d1_bridge_nonces_expiry ON d1_bridge_nonces(expires_at)'),
  ]);
}

function response(status,code,data=null) {
  return new Response(JSON.stringify(data===null?{code}:{code,data}),{status,headers:{
    'content-type':'application/json; charset=utf-8','cache-control':'no-store','x-content-type-options':'nosniff',
  }});
}
async function readBody(req){
  const advertised=req.headers.get('content-length');
  if(advertised!==null&&(!/^\d+$/.test(advertised)||Number(advertised)>MAX_BYTES))throw new Error('size');
  if(!req.body)throw new Error('missing body');
  const reader=req.body.getReader(),parts=[];
  let size=0;
  try{
    while(true){
      const {value,done}=await reader.read();
      if(done)break;
      size+=value.byteLength;
      if(size>MAX_BYTES){await reader.cancel();throw new Error('size');}
      parts.push(value);
    }
  }finally{reader.releaseLock();}
  const result=new Uint8Array(size);
  let offset=0;
  for(const p of parts){result.set(p,offset);offset+=p.byteLength;}
  return result;
}
function shape(value,required,optional=[]){
  if(!value||typeof value!=='object'||Array.isArray(value))throw new Error('shape');
  const keys=Object.keys(value);
  if(required.some(k=>!Object.hasOwn(value,k))||keys.some(k=>!required.includes(k)&&!optional.includes(k)))throw new Error('shape');
}
function actorShape(actor,route){
  if(!actor||typeof actor!=='object')throw new Error('actor');
  if(route==='/internal/v1/cash-payments'){
    shape(actor,['kind','userId','tenantId','scope','canRecordPayments']);
    if(actor.kind!=='FRONT_DESK'||actor.canRecordPayments!==true)throw new Error('actor');
    return;
  }
  if(actor.kind==='GUEST')shape(actor,['kind','scope']);
  else if(actor.kind==='CUSTOMER')shape(actor,['kind','userId','scope']);
  else if(actor.kind==='FRONT_DESK'){
    shape(actor,['kind','userId','tenantId','scope','canCreateBookings']);
    if(actor.canCreateBookings!==true)throw new Error('actor');
  }else throw new Error('actor');
}
function payloadShape(body,path){
  if(path==='/internal/v1/listing-inquiry'){
    if(!validateInquiry(body))throw new Error('invalid inquiry');
  }else if(path==='/internal/v1/public-venues'){
    if(!validateVenueSearch(body))throw new Error('unsupported venue search');
  }else if(path==='/internal/v1/session'){
    if(!validateSession(body))throw new Error('invalid session');
  }else if(path==='/internal/v1/authorize-principal'){
    shape(body,['userId','scope','tenantId','locationId','permission']);
    if(!validatePrincipalRequest(body))throw new Error('principal');
  }else if(path==='/internal/v1/reservations'){
    shape(body,['actor','command','pricing']);
    actorShape(body.actor,path);
    shape(body.command,['requestKey','hallId','eventDate','slot','guestCount','customerName','customerPhone','eventType','cashReceived'],['customerEmail','transactionReference']);
    shape(body.pricing,['approved','perHead','tax','discount']);
    if(body.pricing.approved!==true)throw new Error('pricing');
  }else if(path==='/internal/v1/cash-payments'){
    shape(body,['actor','command']);
    actorShape(body.actor,path);
    shape(body.command,['requestKey','bookingId','amount','paymentType','paymentMethod'],['transactionReference','notes']);
  }else{
    shape(body,['limit']);
    if(!Number.isSafeInteger(body.limit)||body.limit<1||body.limit>100)throw new Error('limit');
  }
}

export default {async fetch(request,env){
  // This binding is intentionally local QA only; no live switch exists.
  if(env.RIWAJ_BRIDGE_MODE!=='local-qa'||env.RIWAJ_BILLING_ENABLED!=='false'||env.RIWAJ_KITCHEN_ENABLED!=='false')return response(503,'bridge_disabled');
  const url=new URL(request.url),path=url.pathname;
  const keyId=ROUTES.get(path);
  if(!keyId||url.search||request.method!=='POST')return response(404,'not_found');
  if(request.headers.get('content-type')?.split(';',1)[0].trim().toLowerCase()!=='application/json')return response(415,'unsupported_content_type');
  // Independent scheduler and backend keys, exact audience and route key id.
  if(keyId==='session'&&env.RIWAJ_SESSION_MODE!=='local-qa')return response(503,'bridge_disabled');
  const secret=keyId==='backend'?env.RIWAJ_BACKEND_KEY_HEX:keyId==='session'?env.RIWAJ_SESSION_KEY_HEX:env.RIWAJ_SCHEDULER_KEY_HEX;
  if(typeof secret!=='string'||!(/^[0-9a-fA-F]{64}$/.test(secret)))return response(503,'bridge_disabled');
  if(env.RIWAJ_BACKEND_KEY_HEX?.toLowerCase()===env.RIWAJ_SCHEDULER_KEY_HEX?.toLowerCase()||(env.RIWAJ_SESSION_KEY_HEX&&[env.RIWAJ_BACKEND_KEY_HEX,env.RIWAJ_SCHEDULER_KEY_HEX].some(k=>k?.toLowerCase()===env.RIWAJ_SESSION_KEY_HEX.toLowerCase())))return response(503,'bridge_disabled');
  const stamp=request.headers.get('x-riwaj-timestamp'),nonce=request.headers.get('x-riwaj-nonce'),sig=request.headers.get('x-riwaj-signature');
  if(request.headers.get('x-riwaj-key-id')!==keyId||typeof stamp!=='string'||!/^\d{10}$/.test(stamp)
      ||typeof nonce!=='string'||!/^[0-9a-f]{32}$/.test(nonce)||typeof sig!=='string'||!/^[0-9a-f]{64}$/.test(sig))return response(401,'unauthorized');
  const now=new Date(),seconds=Math.floor(+now/1000);
  if(Math.abs(seconds-Number(stamp))>WINDOW_SECONDS)return response(401,'unauthorized');
  let bytes;
  try{bytes=await readBody(request);}catch{return response(413,'invalid_body_size');}
  // WebCrypto verify performs authenticated comparison without manual
  // early-return string comparison of the signature.
  try{
    const key=await crypto.subtle.importKey('raw',unhex(secret),{name:'HMAC',hash:'SHA-256'},false,['verify']);
    const auth=await crypto.subtle.verify('HMAC',key,unhex(sig),
      encoder.encode(signingText(keyId,request.method,path,stamp,nonce,await sha256(bytes))));
    if(!auth)return response(401,'unauthorized');
  }catch{return response(401,'unauthorized');}
  let body;
  try{body=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(bytes));payloadShape(body,path);}catch{return response(400,'invalid_payload');}
  // One authenticated envelope may run only once. A network retry signs a
  // fresh nonce and reuses the stable operation request key (domain idempotency).
  // Do not apply this to unverified signatures to avoid unauthenticated writes.
  try{
    const consumed=await env.DB.prepare('INSERT INTO d1_bridge_nonces(key_id,nonce,expires_at) VALUES(?,?,?) ON CONFLICT(key_id,nonce) DO NOTHING')
      .bind(keyId,nonce,Number(stamp)+WINDOW_SECONDS+1).run();
    if(consumed.meta.changes!==1)return response(409,'replayed_envelope');
  }catch{return response(503,'retry_with_new_envelope');}
  const trusted={billingEnabled:false,kitchenEnabled:false,appTimezone:'UTC',now,actor:body.actor,pricing:body.pricing};
  try{
    let result;
    if(path==='/internal/v1/listing-inquiry')result=await submitListingInquiry(env.DB,body,now);
    else if(path==='/internal/v1/public-venues')result=await searchPublicVenues(env.DB,body,now);
    else if(path==='/internal/v1/session')result=await sessionOperation(env.DB,body,now);
    else if(path==='/internal/v1/authorize-principal')result=await authorizePrincipal(env.DB,body,now);
    else if(path==='/internal/v1/reservations')result=await createReservation(env.DB,body.command,trusted);
    else if(path==='/internal/v1/cash-payments')result=await recordCashPayment(env.DB,body.command,trusted);
    else result={cancelled:await expireHolds(env.DB,{schedulerAuthorized:true,appTimezone:'UTC',now},body.limit)};
    return response(200,'ok',result);
  }catch{
    // An upstream timeout/unknown outcome must not become a false booking
    // confirmation. No SQL errors, PII, traces or credentials in responses/logs.
    return response(503,'operation_unavailable_or_unconfirmed');
  }
}};
