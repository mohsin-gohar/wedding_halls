import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnapshot, compile, ident } from './schema-compiler.mjs';

test('compile exact schema metadata and materialize all 104 synthetic D1 tables', async () => {
  const source = await loadSnapshot();
  const mapped = compile(source);
  assert.equal(mapped.productionReady, false);
  assert.equal(mapped.conversions.length, 110);
  assert.equal(mapped.incompatible.length, 641);
  assert.equal(mapped.indexes.length, 303);
  const mf = new Miniflare({
    workers: [{ config: {
      name: 'riwaj-d1-schema-projection', compatibilityDate: '2026-12-17',
      manifest: { mainModule: 'index.js', modules: {
        'index.js': { type: 'esm', contents: 'export default { fetch() { return new Response("local QA only", {status:404}); } };' },
      } },
      env: { DB: { type: 'd1', id: 'ae91db5e-1a2a-4b3f-9b12-5024d2027003' } },
    } }],
    cf: false, enableDevRegistry: false, host: '127.0.0.1',
  });
  try {
    const db = await mf.getD1Database('DB');
    await db.batch(mapped.statements.map(s => db.prepare(s)));
    const tables = await db.prepare("SELECT name FROM sqlite_schema WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name").all();
    assert.deepEqual(tables.results.map(x => x.name).sort(), source.tables.map(t => t.TABLE_NAME).sort());
    let columnCount = 0;
    let foreignCount = 0;
    let indexCount = 0;
    for (const table of source.tables) {
      const name = table.TABLE_NAME;
      const sourceColumns = source.columns.filter(c => c.TABLE_NAME === name);
      const sourcePk = source.indexes.filter(i => i.TABLE_NAME === name && i.INDEX_NAME === 'PRIMARY');
      const [columnResult, fkResult, indexResult] = await db.batch([
        db.prepare('PRAGMA table_info(' + ident(name) + ')'),
        db.prepare('PRAGMA foreign_key_list(' + ident(name) + ')'),
        db.prepare('PRAGMA index_list(' + ident(name) + ')'),
      ]);
      const actualColumns = columnResult.results;
      columnCount += actualColumns.length;
      assert.deepEqual(actualColumns.map(c => c.name), sourceColumns.map(c => c.COLUMN_NAME), name + ' columns');
      assert.deepEqual(actualColumns.filter(c => c.pk).sort((a,b) => a.pk - b.pk).map(c => c.name), sourcePk.map(i => i.COLUMN_NAME), name + ' PK');
      for (let n = 0; n < actualColumns.length; n++) {
        const actual = actualColumns[n];
        const expected = sourceColumns[n];
        assert.equal(Boolean(actual.notnull) || Boolean(actual.pk), expected.IS_NULLABLE === 'NO', name + '.' + expected.COLUMN_NAME + ' nullability');
      }
      const fkActual = fkResult.results.map(f => [f.from, f.table, f.to, f.on_delete, f.on_update].join('|')).sort();
      const fkExpected = source.foreign_keys.filter(f => f.TABLE_NAME === name).map(f =>
        [f.COLUMN_NAME, f.REFERENCED_TABLE_NAME, f.REFERENCED_COLUMN_NAME, f.DELETE_RULE, f.UPDATE_RULE].join('|')).sort();
      assert.deepEqual(fkActual, fkExpected, name + ' foreign key mappings');
      foreignCount += fkActual.length;
      const expectedIndexes = mapped.indexes.filter(i => i.table === name);
      const actualIndexes = indexResult.results.filter(i => i.origin === 'c');
      assert.equal(actualIndexes.length, expectedIndexes.length, name + ' index count');
      for (const idx of expectedIndexes) {
        const actual = actualIndexes.find(x => x.name === idx.generatedName);
        assert.ok(actual, idx.generatedName);
        assert.equal(Boolean(actual.unique), idx.unique);
        const details = await db.prepare('PRAGMA index_info(' + ident(idx.generatedName) + ')').all();
        assert.deepEqual(details.results.map(c => c.name), idx.columns, idx.generatedName);
      }
      indexCount += actualIndexes.length;
    }
    assert.equal(columnCount, 1296);
    assert.equal(foreignCount, 205);
    assert.equal(indexCount, 303);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length, 0);
    // Verify existing JSON CHECK constraints, not just schema count.
    const check = await db.prepare("SELECT sql FROM sqlite_schema WHERE type='table' AND name='bookings'").first();
    assert.match(check.sql, /json_valid\("addons_json"\)/);
    console.log('Full local D1 DDL parity: 104 tables, 1296 columns, 205 FK columns, 303 named secondary indexes; no rows imported.');
  } finally {
    await mf.dispose();
  }
});

test('unsupported source semantics fail closed instead of dropping a constraint', async () => {
  const source = await loadSnapshot();
  const drift = structuredClone(source);
  drift.checks[0].CHECK_CLAUSE = 'unknown_vendor_expression(x)';
  assert.throws(() => compile(drift), /Unsupported check/);
  const indexDrift = structuredClone(source);
  indexDrift.indexes[0].SUB_PART = 12;
  assert.throws(() => compile(indexDrift), /Unsupported index/);
});
