import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createProjection, exactScaled, exactDecimal, importSyntheticProjection } from './financial-projection.mjs';
import { inventory } from './schema-inventory.mjs';

const fixture = () => {
  const baseBooking = {
    event_date: '2028-02-29', slot_type: 'EVENING', guest_count: 250,
    per_head_rate: '1850.01', hall_rent: '120000.05', addons_total: '1000.50',
    discount_amount: '10.01', tax_amount: '0.00', grand_total: '583493.04',
    advance_paid: '12000.10', balance_due: '571492.94',
    commission_rate: '12.3456', commission_amount: '72036.73', commission_reversed_amount: '0.00',
  };
  return {
    tenants: [{ id: 'ta', currency: 'PKR' }, { id: 'tb', currency: 'PKR' }],
    venues: [{ id: 'va', tenant_id: 'ta' }, { id: 'vb', tenant_id: 'tb' }],
    halls: [{ id: 'ha', tenant_id: 'ta', venue_id: 'va', base_rent: '120000.05' },
      { id: 'hb', tenant_id: 'tb', venue_id: 'vb', base_rent: '95000.00' }],
    bookings: [
      { ...baseBooking, id: 'ba', tenant_id: 'ta', hall_id: 'ha', booking_reference: 'REF-1', status: 'CONFIRMED' },
      { ...baseBooking, id: 'bi', tenant_id: 'ta', hall_id: 'ha', booking_reference: 'REF-2', status: 'INQUIRY',
        advance_paid: '0.00', balance_due: '583493.04', commission_amount: '0.00' },
      { ...baseBooking, id: 'bb', tenant_id: 'tb', hall_id: 'hb', booking_reference: 'REF-1', status: 'CANCELLED',
        advance_paid: '100.00', commission_reversed_amount: '12.34' },
    ],
    payments: [
      { id: 'pa', tenant_id: 'ta', booking_id: 'ba', amount: '12000.10', payment_type: 'TOKEN_ADVANCE',
        payment_method: 'CASH', receipt_no: 'RECEIPT-A', transaction_reference: 'VOUCHER-1' },
      { id: 'pb', tenant_id: 'tb', booking_id: 'bb', amount: '200.00', payment_type: 'TOKEN_ADVANCE',
        payment_method: 'CASH', receipt_no: 'RECEIPT-B', transaction_reference: 'VOUCHER-1' },
      // Historical method and refund labels are preserved, not enabled for new charges.
      { id: 'pc', tenant_id: 'tb', booking_id: 'bb', amount: '100.00', payment_type: 'REFUND',
        payment_method: 'STRIPE', receipt_no: 'RECEIPT-C', transaction_reference: null },
    ],
  };
};

function localD1() {
  return new Miniflare({
    workers: [{ config: {
      name: 'riwaj-d1-financial-projection', compatibilityDate: '2026-12-17',
      manifest: { mainModule: 'index.js', modules: {
        'index.js': { type: 'esm', contents: 'export default { fetch() { return new Response("local QA only", {status:404}); } };' },
      } },
      env: { DB: { type: 'd1', id: 'ae91db5e-1a2a-4b3f-9b12-5024d2027002' } },
    } }],
    cf: false, enableDevRegistry: false, host: '127.0.0.1',
  });
}

test('inventory identifies original financial migration and hardening paths', async () => {
  const entries = await inventory();
  assert.equal(entries.length, 103); // pinned baseline, update deliberately when migrations change
  const booking = entries.find(row => row.name.endsWith('_create_bookings_table.php'));
  assert.ok(booking.tables.some(row => row.table === 'bookings' && row.operation === 'create'));
  assert.deepEqual(booking.decimals.find(row => row.column === 'grand_total'), { column: 'grand_total', precision: 12, scale: 2 });
  const hardening = entries.find(row => row.name.includes('cash_only_financial_integrity'));
  assert.equal(hardening.flags.mysqlBranch, true);
  assert.equal(hardening.flags.rawSql, true);
  assert.equal(hardening.flags.dataTransform, true);
});

test('decimal mapping is exact, including scale and bounded extremes', () => {
  for (const [value, precision, scale] of [
    ['0.00', 12, 2], ['0.01', 12, 2], ['9999999999.99', 12, 2],
    ['-12.34', 12, 2], ['0.0001', 8, 4], ['12.3456', 8, 4],
  ]) assert.equal(exactDecimal(exactScaled(value, precision, scale), scale), value);
  for (const bad of [null, 12.34, '1e3', '1.001', '10000000000.00', 'NaN', ' 1.00']) {
    assert.throws(() => exactScaled(bad, 12, 2));
  }
});

test('synthetic D1 financial projection preserves values, states and tenant references', async () => {
  const mf = localD1();
  try {
    const db = await mf.getD1Database('DB');
    await createProjection(db);

    const f = fixture();
    // A late FK failure rolls back the whole fixture rather than leaving partial rows.
    const corrupt = fixture();
    corrupt.payments[2].tenant_id = 'ta';
    await assert.rejects(importSyntheticProjection(db, corrupt));
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM tenants').first()).n, 0);

    // A source decimal with excess precision must not be silently rounded.
    const imprecise = fixture();
    imprecise.bookings[0].grand_total = '583493.041';
    await assert.rejects(importSyntheticProjection(db, imprecise));
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM tenants').first()).n, 0);

    await importSyntheticProjection(db, f);
    for (const table of ['tenants', 'venues', 'halls', 'bookings', 'payments']) {
      assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM ' + table).first()).n, f[table].length);
    }
    for (const source of f.bookings) {
      const saved = await db.prepare('SELECT * FROM bookings WHERE id = ?').bind(source.id).first();
      for (const field of ['per_head_rate', 'hall_rent', 'addons_total', 'discount_amount', 'tax_amount', 'grand_total',
        'advance_paid', 'balance_due', 'commission_amount', 'commission_reversed_amount']) {
        assert.equal(exactDecimal(saved[field + '_scaled'], 2), source[field], field);
      }
      assert.equal(exactDecimal(saved.commission_rate_scaled, 4), source.commission_rate);
      assert.equal(saved.status, source.status);
      assert.equal(saved.event_date, source.event_date);
      assert.equal(saved.booking_reference, source.booking_reference);
    }
    for (const source of f.payments) {
      const saved = await db.prepare('SELECT * FROM payments WHERE id = ?').bind(source.id).first();
      assert.equal(exactDecimal(saved.amount_scaled, 2), source.amount);
      assert.equal(saved.payment_method, source.payment_method);
      assert.equal(saved.payment_type, source.payment_type);
      assert.equal(saved.receipt_no, source.receipt_no);
      assert.equal(saved.transaction_reference, source.transaction_reference);
    }
    const sums = await db.prepare(`SELECT tenant_id, SUM(CASE WHEN payment_type='REFUND' THEN -amount_scaled
      ELSE amount_scaled END) AS net FROM payments GROUP BY tenant_id ORDER BY tenant_id`).all();
    assert.deepEqual(sums.results, [{ tenant_id: 'ta', net: 1200010 }, { tenant_id: 'tb', net: 10000 }]);
    assert.equal((await db.prepare('PRAGMA foreign_key_check').all()).results.length, 0);

    // Duplicate import, same tenant/method reference, global receipt uniqueness,
    // and financial history deletes all fail without modifying existing rows.
    await assert.rejects(importSyntheticProjection(db, f));
    await assert.rejects(db.prepare(`INSERT INTO payments VALUES ('dup','ta','ba',100,'TOKEN_ADVANCE','CASH','NEW-RECEIPT','VOUCHER-1')`).run());
    await assert.rejects(db.prepare(`INSERT INTO payments VALUES ('dup','tb','bb',100,'TOKEN_ADVANCE','CASH','RECEIPT-A','NEW-VOUCHER')`).run());
    await assert.rejects(db.prepare("DELETE FROM bookings WHERE id = 'ba'").run());
    await assert.rejects(db.prepare("DELETE FROM tenants WHERE id = 'ta'").run());
    await assert.rejects(db.prepare("UPDATE payments SET tenant_id = 'tb' WHERE id = 'pa'").run());
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM payments').first()).n, 3);
    assert.equal((await db.prepare('SELECT COUNT(*) AS n FROM bookings').first()).n, 3);
  } finally {
    await mf.dispose();
  }
});
