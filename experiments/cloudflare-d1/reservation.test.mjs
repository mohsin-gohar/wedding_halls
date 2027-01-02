// Local-only D1 compatibility experiment: synthetic reservations, not the
// production Laravel schema or a deployable API.
import { Miniflare } from 'miniflare';
import { test } from 'node:test';
import assert from 'node:assert/strict';

test('D1 can enforce a scoped reservation and payment batch atomically', async () => {
  const mf = new Miniflare({
    workers: [{
      config: {
        name: 'riwaj-d1-local-qa',
        compatibilityDate: '2026-12-17',
        manifest: {
          mainModule: 'index.js',
          modules: { 'index.js': { type: 'esm', contents: 'export default { fetch() { return new Response("local QA only", {status: 404}); } };' } },
        },
        env: { DB: { type: 'd1', id: 'ae91db5e-1a2a-4b3f-9b12-5024d2027001' } },
      },
    }],
    cf: false,
    enableDevRegistry: false,
    host: "127.0.0.1",
  });

  try {
    const db = await mf.getD1Database('DB');
    await db.batch([
      db.prepare('CREATE TABLE halls (tenant TEXT NOT NULL, id TEXT NOT NULL, PRIMARY KEY (tenant, id))'),
      db.prepare(`CREATE TABLE bookings (
        id TEXT PRIMARY KEY, tenant TEXT NOT NULL, hall TEXT NOT NULL,
        start_minute INTEGER NOT NULL, end_minute INTEGER NOT NULL,
        total_minor INTEGER NOT NULL CHECK (total_minor >= 0),
        CHECK (end_minute > start_minute),
        FOREIGN KEY (tenant, hall) REFERENCES halls(tenant, id)
      )`),
      db.prepare('CREATE INDEX bookings_slot_idx ON bookings(tenant, hall, start_minute, end_minute)'),
      db.prepare(`CREATE TRIGGER no_overlap BEFORE INSERT ON bookings
        WHEN EXISTS (SELECT 1 FROM bookings WHERE tenant = NEW.tenant AND hall = NEW.hall
          AND start_minute < NEW.end_minute AND end_minute > NEW.start_minute)
        BEGIN SELECT RAISE(ABORT, 'slot conflict'); END`),
      db.prepare(`CREATE TABLE payments (
        id TEXT PRIMARY KEY, booking_id TEXT NOT NULL UNIQUE REFERENCES bookings(id),
        amount_minor INTEGER NOT NULL CHECK (amount_minor > 0)
      )`),
      db.prepare("INSERT INTO halls(tenant,id) VALUES ('tenant-a','hall-a'), ('tenant-b','hall-b')"),
    ]);
    const reserve = (id, tenant, hall, start, end, cash) => db.batch([
      db.prepare('INSERT INTO bookings VALUES (?, ?, ?, ?, ?, ?)').bind(id, tenant, hall, start, end, 100000),
      db.prepare('INSERT INTO payments VALUES (?, ?, ?)').bind('payment-' + id, id, cash),
    ]);
    const count = async (table) => {
      // Table names are fixed in this synthetic test, never client input.
      return (await db.prepare('SELECT COUNT(*) AS n FROM ' + table).first()).n;
    };

    // Concurrent overlapping reservations: exactly one atomic batch wins.
    const attempts = await Promise.allSettled([
      reserve('booking-1', 'tenant-a', 'hall-a', 100, 200, 2500),
      reserve('booking-2', 'tenant-a', 'hall-a', 150, 250, 2500),
    ]);
    assert.equal(attempts.filter(x => x.status === 'fulfilled').length, 1);
    assert.equal(attempts.filter(x => x.status === 'rejected').length, 1);
    assert.equal(await count('bookings'), 1);
    assert.equal(await count('payments'), 1);

    // A failed second statement must roll back its preceding booking insert.
    await assert.rejects(reserve('booking-invalid', 'tenant-a', 'hall-a', 300, 400, -1));
    assert.equal(await count('bookings'), 1);
    assert.equal(await count('payments'), 1);

    // Foreign hall binding must fail without any payment.
    await assert.rejects(reserve('booking-foreign', 'tenant-a', 'hall-b', 300, 400, 2500));
    assert.equal(await count('bookings'), 1);
    assert.equal(await count('payments'), 1);

    // Distinct tenants can independently book the same time.
    await reserve('booking-other', 'tenant-b', 'hall-b', 100, 200, 2500);
    assert.equal(await count('bookings'), 2);
    assert.equal(await count('payments'), 2);

    // Explicit interactive PDO-style transactions are unsupported in D1.
    // The production API rejects BEGIN; this is checked separately in its docs
    // because the emulator may not exactly match hosted D1's behavior.
  } finally {
    await mf.dispose();
  }
});
