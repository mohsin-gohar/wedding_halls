// Dedicated local QA store; not the native Laravel sessions table.
// Only authenticated backend service can invoke. PHP owns AEAD encryption.
const TTL=7200;
const id=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const version=v=>Number.isSafeInteger(v)&&v>=1&&v<1_000_000_000;
const cipher=v=>typeof v==='string'&&v.length>=40&&v.length<=11000&&v.length%4===0
  &&/^[A-Za-z0-9+/]+={0,2}$/.test(v);
const keys=(o,expected)=>Object.keys(o).length===expected.length&&expected.every(k=>Object.hasOwn(o,k));
export function validateSession(q){
  if(!q||typeof q!=='object'||Array.isArray(q)||!id(q.id)) return false;
  switch(q.op){
    case 'read': case 'revoke': return keys(q,['op','id']);
    case 'create': return keys(q,['op','id','ciphertext'])&&cipher(q.ciphertext);
    case 'write': return keys(q,['op','id','version','ciphertext'])&&version(q.version)&&cipher(q.ciphertext);
    case 'rotate': return keys(q,['op','id','version','newId','ciphertext'])&&version(q.version)&&id(q.newId)&&q.id!==q.newId&&cipher(q.ciphertext);
    default:return false;
  }
}
export async function installSessionTable(db){
  await db.batch([
    db.prepare(`CREATE TABLE d1_qa_sessions (
      id TEXT PRIMARY KEY, version INTEGER NOT NULL CHECK(version BETWEEN 1 AND 1000000000),
      ciphertext TEXT, expires_at INTEGER NOT NULL, revoked INTEGER NOT NULL DEFAULT 0 CHECK(revoked IN(0,1)),
      rotation_marker TEXT,
      CHECK((revoked=0 AND ciphertext IS NOT NULL AND rotation_marker IS NULL) OR (revoked=1 AND ciphertext IS NULL))
    ) STRICT`),
    db.prepare('CREATE INDEX d1_qa_sessions_expiry ON d1_qa_sessions(expires_at)'),
  ]);
}
export async function sessionOperation(db,q,now=new Date()){
  if(!validateSession(q)||!Number.isFinite(+now))throw new Error('invalid session operation');
  const ts=Math.floor(+now/1000),expiry=ts+TTL;
  const decision=(changed,v)=>changed===1?{applied:true,version:v}:{applied:false};
  switch(q.op){
    case 'read':{
      const row=await db.prepare('SELECT version,ciphertext,expires_at FROM d1_qa_sessions WHERE id=? AND revoked=0 AND expires_at>?')
        .bind(q.id,ts).first();
      return row?{found:true,version:row.version,ciphertext:row.ciphertext,expiresAt:row.expires_at}:{found:false};
    }
    case 'create':{
      const result=await db.prepare('INSERT INTO d1_qa_sessions(id,version,ciphertext,expires_at) VALUES(?,1,?,?) ON CONFLICT(id) DO NOTHING')
        .bind(q.id,q.ciphertext,expiry).run();
      return decision(result.meta.changes,1);
    }
    case 'write':{
      const result=await db.prepare('UPDATE d1_qa_sessions SET version=version+1,ciphertext=?,expires_at=? WHERE id=? AND version=? AND revoked=0 AND expires_at>?')
        .bind(q.ciphertext,expiry,q.id,q.version,ts).run();
      return decision(result.meta.changes,q.version+1);
    }
    case 'revoke':{
      // Keep a tombstone even if the id did not exist. Never reuse an ID.
      await db.prepare(`INSERT INTO d1_qa_sessions(id,version,ciphertext,expires_at,revoked) VALUES(?,1,NULL,?,1)
        ON CONFLICT(id) DO UPDATE SET revoked=1,ciphertext=NULL,rotation_marker=NULL`).bind(q.id,ts).run();
      return {applied:true};
    }
    case 'rotate':{
      // Each rotation uses an unused random id. Existing target conflicts
      // roll back the batch. Old row requires a fresh version and active TTL.
      // A repeat of an old successful rotation must not revive the target:
      // a fresh random operation marker binds the second statement to the first.
      const marker=crypto.randomUUID();
      const results=await db.batch([
        db.prepare('UPDATE d1_qa_sessions SET revoked=1,ciphertext=NULL,rotation_marker=? WHERE id=? AND version=? AND revoked=0 AND expires_at>?')
          .bind(marker,q.id,q.version,ts),
        db.prepare('INSERT INTO d1_qa_sessions(id,version,ciphertext,expires_at) SELECT ?,1,?,? WHERE EXISTS(SELECT 1 FROM d1_qa_sessions WHERE id=? AND revoked=1 AND rotation_marker=?)')
          .bind(q.newId,q.ciphertext,expiry,q.id,marker),
      ]);
      if(results[0].meta.changes!==results[1].meta.changes)throw new Error('rotation mismatch');
      return decision(results[1].meta.changes,1);
    }
  }
}
