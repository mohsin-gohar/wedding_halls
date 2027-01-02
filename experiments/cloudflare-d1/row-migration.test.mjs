import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnapshot,compile,ident } from './schema-compiler.mjs';
import { importSynthetic,compareSynthetic,mapValue } from './row-migration.mjs';

function fixtures(s){
  const out={};
  const json=new Set(s.checks.map(c=>c.TABLE_NAME+'.'+/^json_valid\(`([^\x60]+)`\)$/.exec(c.CHECK_CLAUSE)[1]));
  for(let i=0;i<s.tables.length;i++){
    const t=s.tables[i].TABLE_NAME,row={};
    for(const c of s.columns.filter(c=>c.TABLE_NAME===t)){
      const name=c.COLUMN_NAME;
      let v;
      if(c.DATA_TYPE==='decimal')v='1'+(c.NUMERIC_SCALE?'.'+'1'.repeat(c.NUMERIC_SCALE):'');
      else if(['tinyint','smallint','int','bigint'].includes(c.DATA_TYPE))v='1';
      else if(c.DATA_TYPE==='date')v='2028-02-29';
      else if(c.DATA_TYPE==='time')v='12:34:56';
      else if(['timestamp','datetime'].includes(c.DATA_TYPE))v='2028-02-29 12:34:56';
      else if(c.DATA_TYPE==='enum')v=/'([^']+)'/.exec(c.COLUMN_TYPE)[1];
      else if(json.has(t+'.'+name))v='{"synthetic":true}';
      else if(name==='id'&&c.CHARACTER_MAXIMUM_LENGTH===36)v='00000000-0000-4000-8000-'+String(i+1).padStart(12,'0');
      else v=('qa-'+t+'-'+name).slice(0,c.CHARACTER_MAXIMUM_LENGTH??100);
      row[name]=v;
    }
    out[t]=[row];
  }
  // Match every actual FK (including pivot tables and circular relationships).
  // Repeat propagation to handle a referenced key populated by another FK.
  let changes;
  for(let pass=0;pass<=s.tables.length;pass++){
    changes=0;
    for(const f of s.foreign_keys){
      const dest=out[f.TABLE_NAME][0],src=out[f.REFERENCED_TABLE_NAME][0][f.REFERENCED_COLUMN_NAME];
      if(dest[f.COLUMN_NAME]!==src){dest[f.COLUMN_NAME]=src;changes++;}
    }
    if(!changes)break;
  }
  if(changes)throw new Error('Fixture references did not converge');
  return out;
}

test('all 104 tables and 1296 fields roundtrip synthetic rows with FK and exact decimal parity',async()=>{
  const s=await loadSnapshot();
  const f=fixtures(s);
  const mf=new Miniflare({workers:[{config:{name:'riwaj-d1-row-migration',compatibilityDate:'2026-12-17',
    manifest:{mainModule:'index.js',modules:{'index.js':{type:'esm',contents:'export default {fetch(){return new Response("local QA only",{status:404})}}'}}},
    env:{DB:{type:'d1',id:'ae91db5e-1a2a-4b3f-9b12-5024d2027008'}}}}],
    cf:false,enableDevRegistry:false,host:'127.0.0.1'});
  try{
    const db=await mf.getD1Database('DB');
    await db.batch(compile(s).statements.map(sql=>db.prepare(sql)));
    await assert.rejects(importSynthetic(db,s,f),/non-synthetic/);
    // Preserve optional NULL values instead of inventing source defaults.
    f.bookings[0].customer_email=null;
    f.bookings[0].hold_expires_at=null;
    const corrupt=structuredClone(f);
    corrupt.bookings[0].hall_id='not-a-real-hall';
    await assert.rejects(importSynthetic(db,s,corrupt,{localSynthetic:true}));
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM tenants').first()).n,0); // atomic FK rollback
    const missing=structuredClone(f);delete missing.bookings[0].grand_total;
    await assert.rejects(importSynthetic(db,s,missing,{localSynthetic:true}),/Incomplete source row/);
    const inexact=structuredClone(f);inexact.bookings[0].grand_total='1.001';
    await assert.rejects(importSynthetic(db,s,inexact,{localSynthetic:true}),/conversion refused/);
    await importSynthetic(db,s,f,{localSynthetic:true});
    assert.deepEqual(await compareSynthetic(db,s,f),{tables:104,rows:104,fields:1296,decimalFields:110});
    assert.equal((await db.prepare('SELECT SUM(grand_total) AS total FROM bookings').first()).total,111);
    await assert.rejects(importSynthetic(db,s,f,{localSynthetic:true}),/not empty/);
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM bookings').first()).n,1);
    // Readback must catch a single-cent drift.
    await db.prepare('UPDATE bookings SET grand_total=grand_total+1').run();
    await assert.rejects(compareSynthetic(db,s,f),/Roundtrip mismatch: bookings/);
  }finally{await mf.dispose();}
});
test('metadata mapper rejects unsafe integer/Unicode/date/JSON values without truncation',async()=>{
  const s=await loadSnapshot();
  const c=(t,n)=>s.columns.find(x=>x.TABLE_NAME===t&&x.COLUMN_NAME===n);
  assert.throws(()=>mapValue(c('users','id'),'9007199254740992'),/range/);
  assert.throws(()=>mapValue(c('users','id'),123),/integer/);
  assert.throws(()=>mapValue(c('bookings','event_date'),'2027-02-29'),/date/);
  assert.throws(()=>mapValue(c('users','name'),'é'),/collation/);
  assert.throws(()=>mapValue(c('bookings','addons_json'),'not-json',true),/JSON/);
  assert.throws(()=>mapValue(c('bookings','grand_total'),null),/NULL/);
  assert.equal(mapValue(c('bookings','customer_email'),null),null);
});
