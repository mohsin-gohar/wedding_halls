// Private authorization decision for an already-authenticated backend actor.
// Never use this as password, MFA, session or browser authentication.
import { grants, permissions } from './permission-catalog.mjs';
const platformRoles=new Set(['ROLE_SUPER_ADMIN','ROLE_PLATFORM_SUPPORT','ROLE_PLATFORM_FINANCE','ROLE_CONTENT_MODERATOR']);
const model='App\\Models\\User';
const id=v=>typeof v==='string'&&v.length>0&&v.length<=36;
const denied=()=>({allowed:false});
const date=v=>{
  if(typeof v!=='string'||!/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(v))return NaN;
  const parsed=Date.parse(v.replace(' ','T')+'Z');
  if(!Number.isFinite(parsed)||new Date(parsed).toISOString().slice(0,19)!==v.replace(' ','T'))return NaN;
  return parsed;
};
export function validatePrincipalRequest(q){
  return Number.isSafeInteger(q.userId)&&q.userId>0&&permissions.includes(q.permission)
    && ((q.scope==='platform'&&q.tenantId===null&&q.locationId===null)
      ||(q.scope==='tenant'&&id(q.tenantId)&&(q.locationId===null||id(q.locationId))));
}
export async function authorizePrincipal(db,q,now){
  if(!validatePrincipalRequest(q)||!(now instanceof Date)||!Number.isFinite(+now))return denied();
  // A single statement takes a coherent snapshot of grants, revocations and
  // account/tenant/location eligibility. No secret columns selected.
  const row=await db.prepare(`SELECT u.id,u.role,u.status,u.tenant_id,u.vendor_location_id,
    t.id AS tenant_exists,t.is_active AS tenant_active,t.verification_status,t.subscription_status,
    t.subscription_expires_at,t.trial_ends_at,l.id AS location_exists,l.tenant_id AS location_tenant,l.is_active AS location_active,
    EXISTS(SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id=mr.role_id
      WHERE mr.model_id=u.id AND mr.model_type COLLATE BINARY=? AND r.guard_name COLLATE BINARY='web' AND r.name COLLATE BINARY='ROLE_SUPER_ADMIN') AS assigned_admin,
    EXISTS(SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id=mr.role_id
      WHERE mr.model_id=u.id AND mr.model_type COLLATE BINARY=? AND r.guard_name COLLATE BINARY='web' AND r.name COLLATE BINARY='ROLE_CUSTOMER') AS assigned_customer,
    EXISTS(SELECT 1 FROM permissions p WHERE p.name COLLATE BINARY=? AND p.guard_name COLLATE BINARY='web' AND
      (EXISTS(SELECT 1 FROM model_has_permissions mp WHERE mp.permission_id=p.id AND mp.model_id=u.id AND mp.model_type COLLATE BINARY=?)
      OR EXISTS(SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id=mr.role_id JOIN role_has_permissions rp ON rp.role_id=r.id
         WHERE mr.model_id=u.id AND mr.model_type COLLATE BINARY=? AND r.guard_name COLLATE BINARY='web' AND rp.permission_id=p.id))) AS dynamic_grant
    FROM users u LEFT JOIN tenants t ON t.id=u.tenant_id LEFT JOIN vendor_locations l ON l.id=?
    WHERE u.id=? AND u.deleted_at IS NULL`).bind(model,model,q.permission,model,model,q.locationId,q.userId).first();
  if(!row||row.status!=='ACTIVE')return denied();
  const known=Object.hasOwn(grants,row.role);
  // PermissionMatrix intentionally ignores Spatie overgrants of known roles.
  // For unknown legacy/custom roles it uses actual Spatie grants, never a
  // static fallback. Mixed customer/admin assignments fail closed in this slice.
  if(row.assigned_customer||row.role==='ROLE_CUSTOMER'||(row.assigned_admin&&row.role!=='ROLE_SUPER_ADMIN'))return denied();
  if(!(known?grants[row.role].includes(q.permission):row.dynamic_grant===1))return denied();
  if(q.scope==='platform'){
    if(!platformRoles.has(row.role)||row.tenant_id!==null||row.vendor_location_id!==null)return denied();
  }else{
    // Tenant ERP decisions never grant a platform account access to a tenant.
    if(platformRoles.has(row.role)||row.tenant_id!==q.tenantId||row.tenant_exists!==q.tenantId||row.tenant_active!==1)return denied();
    if(['SUSPENDED','BLOCKED'].includes(row.verification_status)||
      !['ACTIVE','TRIAL','GRACE_PERIOD'].includes(String(row.subscription_status).toUpperCase()))return denied();
    // D1 QA snapshot uses explicit UTC civil timestamps and the native 3-day grace.
    if(row.subscription_expires_at!==null){
      const end=date(row.subscription_expires_at);
      if(!Number.isFinite(end)||+now>end+3*86400000)return denied();
    }else if(row.subscription_status==='TRIAL'&&row.trial_ends_at!==null){
      const end=date(row.trial_ends_at);
      if(!Number.isFinite(end)||+now>end)return denied();
    }
    if(row.vendor_location_id!==null&&q.locationId!==row.vendor_location_id)return denied();
    // Even whole-tenant staff cannot supply a foreign or inactive location.
    if(q.locationId!==null&&(row.location_exists!==q.locationId||row.location_tenant!==q.tenantId||row.location_active!==1))return denied();
  }
  return {allowed:true};
}
