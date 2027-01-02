// Synthetic D1 DDL compiler from actual MariaDB information_schema metadata.
// QA-only: output is deliberately NOT a production cutover or data importer.
import { readFile } from 'node:fs/promises';
import { gunzipSync } from 'node:zlib';
import { createHash } from 'node:crypto';
import { exactScaled } from './financial-projection.mjs';

export const SNAPSHOT_SHA256 = 'c1b9567de9eb4faf6602590beca6cab1596421a8e519666f4d2ef27beb09e889';
export async function loadSnapshot() {
  const raw = gunzipSync(await readFile(new URL('./schema-snapshot.json.gz', import.meta.url)));
  if (createHash('sha256').update(raw).digest('hex') !== SNAPSHOT_SHA256) throw new Error('Snapshot checksum mismatch');
  const snapshot = JSON.parse(raw);
  if (snapshot.source_sha !== '1e11c7e3bddfcb19816c72cf39acdd74da6a12b2'
      || snapshot.schema !== 'riwaj_grand_schema_qa' || !snapshot.engine.startsWith('12.3.4-MariaDB')) {
    throw new Error('Unexpected synthetic schema source');
  }
  return snapshot;
}

// Source-controlled metadata only; reject any unfamiliar identifier/type/syntax.
export const ident = value => {
  if (typeof value !== 'string' || !/^[A-Za-z0-9_]+$/.test(value)) throw new Error('Unsupported identifier: ' + value);
  return '"' + value + '"';
};
const literal = value => "'" + value.replaceAll("'", "''") + "'";
function group(rows, key) {
  const result = new Map();
  for (const row of rows) {
    if (!result.has(row[key])) result.set(row[key], []);
    result.get(row[key]).push(row);
  }
  return result;
}
const integerRange = (type, unsigned) => {
  if (type === 'bigint') return unsigned ? [0, Number.MAX_SAFE_INTEGER] : [-Number.MAX_SAFE_INTEGER, Number.MAX_SAFE_INTEGER];
  const bits = { tinyint: 8, smallint: 16, int: 32 }[type];
  if (!bits) throw new Error('No integer mapping');
  return unsigned ? [0, 2 ** bits - 1] : [-(2 ** (bits - 1)), 2 ** (bits - 1) - 1];
};

function columnSpec(c, autoPrimary) {
  const col = ident(c.COLUMN_NAME);
  const checks = [];
  let affinity;
  let enumValues;
  let scaling = null;
  let collation = '';
  if (['tinyint', 'smallint', 'int', 'bigint'].includes(c.DATA_TYPE)) {
    affinity = 'INTEGER';
    const [lo, hi] = integerRange(c.DATA_TYPE, / unsigned$/.test(c.COLUMN_TYPE));
    checks.push(col + ' BETWEEN ' + lo + ' AND ' + hi);
  } else if (c.DATA_TYPE === 'decimal') {
    affinity = 'INTEGER';
    if (!Number.isSafeInteger(c.NUMERIC_PRECISION) || !Number.isSafeInteger(c.NUMERIC_SCALE)
      || c.NUMERIC_PRECISION > 15 || c.NUMERIC_SCALE > c.NUMERIC_PRECISION) throw new Error('Unsupported precision: ' + c.COLUMN_TYPE);
    scaling = [c.NUMERIC_PRECISION, c.NUMERIC_SCALE];
    const max = 10 ** c.NUMERIC_PRECISION - 1;
    checks.push(col + ' BETWEEN -' + max + ' AND ' + max);
  } else if (['varchar','char','text','longtext','mediumtext','date','time','datetime','timestamp','enum'].includes(c.DATA_TYPE)) {
    affinity = 'TEXT';
    // NOT collation parity: explicit QA approximation. Production must handle
    // MariaDB Unicode folding, trailing spaces and normalization correctly.
    if (c.COLLATION_NAME === 'utf8mb4_unicode_ci') collation = ' COLLATE NOCASE';
    else if (c.COLLATION_NAME === 'utf8mb4_bin') collation = ' COLLATE BINARY';
    else if (c.COLLATION_NAME !== null) throw new Error('Unknown collation: ' + c.COLLATION_NAME);
    if (['varchar','char'].includes(c.DATA_TYPE)) checks.push('length(' + col + ') <= ' + Number(c.CHARACTER_MAXIMUM_LENGTH));
    if (c.DATA_TYPE === 'enum') {
      if (!/^enum\('[A-Za-z0-9_]+(?:','[A-Za-z0-9_]+)*'\)$/.test(c.COLUMN_TYPE)) throw new Error('Unsupported enum');
      enumValues = [...c.COLUMN_TYPE.matchAll(/'([^']+)'/g)].map(m => m[1]);
      checks.push(col + ' IN (' + enumValues.map(literal).join(',') + ')');
    }
  } else throw new Error('Unsupported type ' + c.DATA_TYPE);
  if ((c.EXTRA !== '' && c.EXTRA !== 'auto_increment') || c.GENERATION_EXPRESSION) throw new Error('Unsupported extra/generation: ' + c.EXTRA);
  if ((c.EXTRA === 'auto_increment') !== autoPrimary) throw new Error('Unsupported auto increment');
  let sql = col + ' ' + affinity + collation;
  if (autoPrimary) sql += ' PRIMARY KEY AUTOINCREMENT';
  if (c.IS_NULLABLE === 'NO') sql += ' NOT NULL';
  else if (c.IS_NULLABLE !== 'YES') throw new Error('Unsupported nullability');
  const d = c.COLUMN_DEFAULT;
  if (d === 'NULL') sql += ' DEFAULT NULL';
  else if (d !== null) {
    if (scaling) sql += ' DEFAULT ' + exactScaled(d, ...scaling);
    else if (affinity === 'INTEGER' && /^-?\d+$/.test(d)) {
      if (!Number.isSafeInteger(Number(d))) throw new Error('Unsafe integer default');
      sql += ' DEFAULT ' + d;
    } else if (affinity === 'TEXT' && /^'[^']*'$/.test(d)) sql += ' DEFAULT ' + literal(d.slice(1, -1));
    else if (affinity === 'TEXT' && d === 'current_timestamp()') sql += ' DEFAULT CURRENT_TIMESTAMP';
    else throw new Error('Unsupported default ' + d + ' on ' + c.TABLE_NAME + '.' + c.COLUMN_NAME);
  }
  for (const check of checks) sql += ' CHECK (' + check + ')';
  return { sql, affinity, scaling };
}

export function compile(snapshot) {
  if (snapshot.triggers.length) throw new Error('Unconverted triggers');
  const statements = [];
  const indexes = [];
  const conversions = [];
  const incompatible = [];
  const columns = group(snapshot.columns, 'TABLE_NAME');
  const indexTables = group(snapshot.indexes, 'TABLE_NAME');
  const foreignTables = group(snapshot.foreign_keys, 'TABLE_NAME');
  const checkTables = group(snapshot.checks, 'TABLE_NAME');
  const tableNames = new Set(snapshot.tables.map(t => t.TABLE_NAME));
  for (const t of snapshot.tables) {
    const table = t.TABLE_NAME;
    if (t.TABLE_TYPE !== 'BASE TABLE' || t.ENGINE !== 'InnoDB') throw new Error('Unsupported table ' + table);
    const cols = columns.get(table);
    if (!cols?.length) throw new Error('Missing columns ' + table);
    const indexesByName = group(indexTables.get(table) ?? [], 'INDEX_NAME');
    const pk = indexesByName.get('PRIMARY') ?? [];
    const auto = cols.filter(c => c.EXTRA === 'auto_increment');
    if (auto.length && (auto.length !== 1 || pk.length !== 1 || pk[0].COLUMN_NAME !== auto[0].COLUMN_NAME)) throw new Error('Unsupported auto primary');
    const parts = cols.map(c => {
      const spec = columnSpec(c, auto[0]?.COLUMN_NAME === c.COLUMN_NAME);
      if (spec.scaling) conversions.push({ table, column: c.COLUMN_NAME, precision: spec.scaling[0], scale: spec.scaling[1] });
      if (c.COLLATION_NAME) incompatible.push({ table, column: c.COLUMN_NAME, reason: 'source collation ' + c.COLLATION_NAME + ' requires parity review' });
      return spec.sql;
    });
    if (pk.length && !auto.length) parts.push('PRIMARY KEY (' + pk.map(i => ident(i.COLUMN_NAME)).join(',') + ')');
    for (const [name, members] of indexesByName) {
      if (members.some(i => i.INDEX_TYPE !== 'BTREE' || i.SUB_PART !== null || !i.COLUMN_NAME || !['A','D',null].includes(i.COLLATION)
        || i.NON_UNIQUE !== members[0].NON_UNIQUE)) throw new Error('Unsupported index ' + table + '.' + name);
      if (name === 'PRIMARY') continue;
      const unique = members[0].NON_UNIQUE === 0;
      const generatedName = table + '__' + name;
      indexes.push({ table, name, generatedName, unique, columns: members.map(m => m.COLUMN_NAME),
        sql: 'CREATE ' + (unique ? 'UNIQUE ' : '') + 'INDEX ' + ident(generatedName) + ' ON ' + ident(table) + '('
          + members.map(m => ident(m.COLUMN_NAME) + (m.COLLATION === 'D' ? ' DESC' : '')).join(',') + ')' });
    }
    for (const [name, fk] of group(foreignTables.get(table) ?? [], 'CONSTRAINT_NAME')) {
      const first = fk[0];
      const allowed = ['RESTRICT', 'CASCADE', 'SET NULL', 'NO ACTION'];
      if (!tableNames.has(first.REFERENCED_TABLE_NAME) || first.REFERENCED_TABLE_SCHEMA !== snapshot.schema
          || !allowed.includes(first.DELETE_RULE) || !allowed.includes(first.UPDATE_RULE)
          || fk.some(f => f.REFERENCED_TABLE_NAME !== first.REFERENCED_TABLE_NAME || f.DELETE_RULE !== first.DELETE_RULE || f.UPDATE_RULE !== first.UPDATE_RULE)) {
        throw new Error('Unsupported foreign key ' + name);
      }
      parts.push('CONSTRAINT ' + ident(name) + ' FOREIGN KEY (' + fk.map(f => ident(f.COLUMN_NAME)).join(',') + ') REFERENCES '
        + ident(first.REFERENCED_TABLE_NAME) + '(' + fk.map(f => ident(f.REFERENCED_COLUMN_NAME)).join(',') + ') ON DELETE '
        + first.DELETE_RULE + ' ON UPDATE ' + first.UPDATE_RULE);
    }
    for (const check of checkTables.get(table) ?? []) {
      const m = /^json_valid\(`([A-Za-z0-9_]+)`\)$/.exec(check.CHECK_CLAUSE);
      if (!m || !cols.some(c => c.COLUMN_NAME === m[1])) throw new Error('Unsupported check ' + check.CONSTRAINT_NAME);
      const field = ident(m[1]);
      parts.push('CONSTRAINT ' + ident(check.CONSTRAINT_NAME) + ' CHECK (' + field + ' IS NULL OR json_valid(' + field + '))');
    }
    statements.push('CREATE TABLE ' + ident(table) + ' (\n  ' + parts.join(',\n  ') + '\n) STRICT');
  }
  statements.push(...indexes.map(i => i.sql));
  if (new Set(indexes.map(i => i.generatedName)).size !== indexes.length) throw new Error('Index-name collision');
  if (statements.some(s => Buffer.byteLength(s) >= 100000)) throw new Error('D1 SQL statement too long');
  return { statements, indexes, conversions, incompatible, productionReady: false };
}
