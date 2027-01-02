// Local QA port of ExpireBookingHolds. No production scheduler is configured.
// No cash refund, cancellation penalty, or changes to monetary records.
export async function installHoldExpiryEventTable(db) {
  await db.prepare(`CREATE TABLE d1_hold_expiry_events (
    audit_id TEXT PRIMARY KEY NOT NULL REFERENCES audit_logs(id) ON DELETE RESTRICT,
    booking_id TEXT NOT NULL REFERENCES bookings(id) ON DELETE RESTRICT,
    hold_expires_at TEXT NOT NULL, UNIQUE(booking_id,hold_expires_at)
  ) STRICT`).run();
}
export async function expireHolds(db,trusted,limit=100) {
  if(trusted.schedulerAuthorized!==true||trusted.appTimezone!=='UTC'
    ||!(trusted.now instanceof Date)||!Number.isFinite(+trusted.now))throw new Error('Invalid scheduler context');
  if(!Number.isSafeInteger(limit)||limit<1||limit>100)throw new Error('Invalid batch size');
  const now=trusted.now.toISOString().slice(0,19).replace('T',' ');
  const candidates=await db.prepare(`SELECT id FROM bookings WHERE status COLLATE BINARY='HOLD' AND hold_expires_at IS NOT NULL
    AND hold_expires_at<=? ORDER BY id LIMIT ?`).bind(now,limit).all();
  let cancelled=0;
  for(const {id} of candidates.results){
    const auditId=crypto.randomUUID();
    // Both operations in one D1 batch. Audit is INSERT SELECT against the
    // rechecked candidate (not a stale read); update only if that audit exists.
    // A second scheduler after the first commit sees no qualifying HOLD and
    // therefore writes no duplicate audit or note.
    const audit=db.prepare(`INSERT INTO audit_logs(id,tenant_id,action,entity_type,entity_id,description,created_at,updated_at)
      SELECT ?,tenant_id,'BOOKING_HOLD_EXPIRED','Booking',id,
      'Hold '||COALESCE(booking_reference,id)||' on '||event_date||' '||slot_type||' expired and was cancelled.',?,?
      FROM bookings WHERE id=? AND status COLLATE BINARY='HOLD' AND hold_expires_at IS NOT NULL AND hold_expires_at<=?`)
      .bind(auditId,now,now,id,now);
    const change=db.prepare(`UPDATE bookings SET status='CANCELLED',
      notes=trim(CASE WHEN notes IS NOT NULL AND notes<>'' THEN notes||char(10) ELSE '' END||
        'Hold expired automatically at '||hold_expires_at||'.'),updated_at=?
      WHERE id=? AND status COLLATE BINARY='HOLD' AND hold_expires_at IS NOT NULL AND hold_expires_at<=?
      AND EXISTS(SELECT 1 FROM audit_logs WHERE id=? AND entity_id=bookings.id AND tenant_id=bookings.tenant_id)`)
      .bind(now,id,now,auditId);
    // If an audit was inserted but the UPDATE was suppressed, the NOT NULL
    // booking_id on this dependent event forces rollback of that audit.
    const marker=db.prepare(`INSERT INTO d1_hold_expiry_events(audit_id,booking_id,hold_expires_at)
      SELECT a.id,CASE WHEN b.status='CANCELLED' THEN b.id ELSE NULL END,b.hold_expires_at
      FROM audit_logs a JOIN bookings b ON b.id=a.entity_id AND b.tenant_id=a.tenant_id WHERE a.id=?`).bind(auditId);
    const outcome=await db.batch([audit,change,marker]);
    if(outcome[0].meta.changes!==outcome[1].meta.changes||outcome[1].meta.changes!==outcome[2].meta.changes
      ||outcome[1].meta.changes>1)throw new Error('Unexpected hold expiry outcome');
    cancelled+=outcome[1].meta.changes;
  }
  return cancelled;
}
