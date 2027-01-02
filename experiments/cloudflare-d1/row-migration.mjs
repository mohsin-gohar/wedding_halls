// Metadata-driven local synthetic import harness, NOT a production data importer.
import { ident } from './schema-compiler.mjs';
import { exactScaled, exactDecimal } from './financial-projection.mjs';

function integer(v,c){
  if(typeof v!=='string'||!/^(-?)(0|[1-9]\d*)$/.test(v))throw new Error('Noncanonical integer source');
  const n=BigInt(v),unsigned=/ unsigned$/.test(c.COLUMN_TYPE);
  const bits={tinyint:8,smallint:16,int:32,bigint:64}[c.DATA_TYPE];
  const lo=unsigned?0n:-(1n<<BigInt(bits-1)),hi=unsigned?(1n<<BigInt(bits))-1n:(1n<<BigInt(bits-1))-1n;
  if(n<lo||n>hi||n>BigInt(Number.MAX_SAFE_INTEGER)||n<BigInt(Number.MIN_SAFE_INTEGER))throw new Error('Out of exact integer range');
  return Number(n);
}
function date(v){
  if(!/^\d{4}-\d\d-\d\d$/.test(v))throw new Error('Invalid date');
  const d=new Date(v+'T00:00:00Z');
  if(!Number.isFinite(+d)||d.toISOString().slice(0,10)!==v||v.slice(0,4)==='0000')throw new Error('Invalid date');
}
function temporal(v,c){
  if(c.DATA_TYPE==='date')date(v);
  else if(c.DATA_TYPE==='time'){
    const m=/^-?(\d{2,3}):([0-5]\d):([0-5]\d)$/.exec(v);
    if(!m||Number(m[1])>838)throw new Error('Invalid time');
  }else{
    const m=/^(\d{4}-\d\d-\d\d) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/.exec(v);
    if(!m)throw new Error('Noncanonical timestamp');date(m[1]);
  }
  return v;
}
export function mapValue(c,v,isJson=false){
  if(v===null){if(c.IS_NULLABLE!=='YES')throw new Error('Unexpected NULL');return null;}
  if(c.DATA_TYPE==='decimal')return exactScaled(v,c.NUMERIC_PRECISION,c.NUMERIC_SCALE);
  if(['tinyint','smallint','int','bigint'].includes(c.DATA_TYPE))return integer(v,c);
  if(typeof v!=='string'||!v.isWellFormed())throw new Error('Expected valid source text');
  if(['date','time','datetime','timestamp'].includes(c.DATA_TYPE))return temporal(v,c);
  if(!['varchar','char','text','longtext','mediumtext','enum'].includes(c.DATA_TYPE))throw new Error('Unsupported source type');
  if(c.COLLATION_NAME==='utf8mb4_unicode_ci' && /[^\x20-\x7e\n\r\t]/.test(v))throw new Error('Unreviewed Unicode collation');
  if(c.COLLATION_NAME&& !['utf8mb4_unicode_ci','utf8mb4_bin'].includes(c.COLLATION_NAME))throw new Error('Unreviewed collation');
  if(c.CHARACTER_MAXIMUM_LENGTH!==null && [...v].length>c.CHARACTER_MAXIMUM_LENGTH)throw new Error('Text exceeds column length');
  if(c.DATA_TYPE==='enum'&&!([...c.COLUMN_TYPE.matchAll(/'([^']+)'/g)].map(m=>m[1]).includes(v)))throw new Error('Unknown enum');
  if(isJson){try{JSON.parse(v);}catch{throw new Error('Invalid JSON');}}
  return v;
}
export function unmapValue(c,v){
  if(v===null)return null;
  if(c.DATA_TYPE==='decimal')return exactDecimal(v,c.NUMERIC_SCALE);
  if(['tinyint','smallint','int','bigint'].includes(c.DATA_TYPE)){if(!Number.isSafeInteger(v))throw new Error('Unsafe readback integer');return String(v);}
  if(typeof v!=='string')throw new Error('Unexpected readback type');
  return v;
}
const jsonFields=s=>new Set(s.checks.map(c=>{const m=/^json_valid\(`([A-Za-z0-9_]+)`\)$/.exec(c.CHECK_CLAUSE);if(!m)throw new Error('Unknown check');return c.TABLE_NAME+'.'+m[1];}));
export async function importSynthetic(db,snapshot,fixture,options={}){
  if(options.localSynthetic!==true)throw new Error('Refusing non-synthetic import');
  // Explicit synthetic data only. All tables and all columns must be supplied;
  // never backfill omitted fields/defaults or silently coerce historic values.
  const names=snapshot.tables.map(t=>t.TABLE_NAME),json=jsonFields(snapshot);
  if(Object.keys(fixture).length!==names.length||names.some(t=>!Object.hasOwn(fixture,t)||!Array.isArray(fixture[t])))throw new Error('Incomplete table set');
  if(names.reduce((n,t)=>n+fixture[t].length,0)>500)throw new Error('Synthetic fixture exceeds limit');
  const commands=[];
  for(const table of names){
    const cols=snapshot.columns.filter(c=>c.TABLE_NAME===table);
    for(const row of fixture[table]){
      if(Object.keys(row).length!==cols.length||cols.some(c=>!Object.hasOwn(row,c.COLUMN_NAME)))throw new Error('Incomplete source row: '+table);
      let vals;
      try{vals=cols.map(c=>mapValue(c,row[c.COLUMN_NAME],json.has(table+'.'+c.COLUMN_NAME)));}catch(e){throw new Error('Row conversion refused for '+table,{cause:e});}
      commands.push(db.prepare('INSERT INTO '+ident(table)+' ('+cols.map(c=>ident(c.COLUMN_NAME)).join(',')+') VALUES ('+cols.map(()=>'?').join(',')+')').bind(...vals));
    }
  }
  // Synthetic clean database only, no overwrite. Test fixture is tiny and
  // all-or-nothing: defer FK validation until batch commit for circular edges.
  const existing=await db.batch(names.map(t=>db.prepare('SELECT COUNT(*) AS n FROM '+ident(t))));
  if(existing.some(r=>r.results[0].n!==0))throw new Error('Target is not empty');
  if(commands.length)await db.batch([db.prepare('PRAGMA defer_foreign_keys=ON'),...commands]);
}
export async function compareSynthetic(db,snapshot,fixture){
  const tables=snapshot.tables.map(t=>t.TABLE_NAME);
  const results=await db.batch(tables.map(t=>db.prepare('SELECT * FROM '+ident(t))));
  let rows=0,fields=0,decimalFields=0;
  for(let i=0;i<tables.length;i++){
    const table=tables[i],cols=snapshot.columns.filter(c=>c.TABLE_NAME===table);
    const normalize=row=>JSON.stringify(cols.map(c=>c.DATA_TYPE==='decimal'&&row[c.COLUMN_NAME]!==null
      ?exactDecimal(exactScaled(row[c.COLUMN_NAME],c.NUMERIC_PRECISION,c.NUMERIC_SCALE),c.NUMERIC_SCALE):row[c.COLUMN_NAME]));
    const expected=fixture[table].map(normalize).sort();
    const actual=results[i].results.map(row=>normalize(Object.fromEntries(cols.map(c=>[c.COLUMN_NAME,unmapValue(c,row[c.COLUMN_NAME])])))).sort();
    if(JSON.stringify(expected)!==JSON.stringify(actual))throw new Error('Roundtrip mismatch: '+table);
    rows+=actual.length;fields+=actual.length*cols.length;decimalFields+=actual.length*cols.filter(c=>c.DATA_TYPE==='decimal').length;
  }
  if((await db.prepare('PRAGMA foreign_key_check').all()).results.length)throw new Error('Foreign-key mismatch');
  return {tables:tables.length,rows,fields,decimalFields};
}
