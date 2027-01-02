// Phase-2 proof: a deliberately partial financial projection of real Riwaj
// table fields. It does not contain names/phones/IDs of real people, auth,
// workflow logic or a complete database import. Never use against production.

const SLOTS = ['AFTERNOON', 'EVENING', 'NIGHT', 'FULL_DAY'];
const STATUSES = ['INQUIRY', 'HOLD', 'CONFIRMED', 'COMPLETED', 'CANCELLED'];
const PAYMENT_TYPES = ['TOKEN_ADVANCE', 'SECOND_INSTALLMENT', 'FINAL_SETTLEMENT', 'SECURITY_DEPOSIT', 'REFUND'];
const PAYMENT_METHODS = ['CASH', 'BANK_TRANSFER', 'ONLINE', 'JAZZCASH', 'EASYPAISA', 'CREDIT_CARD', 'CHEQUE', 'STRIPE'];
const MONEY = ['hall_rent', 'addons_total', 'discount_amount', 'tax_amount', 'grand_total', 'advance_paid',
  'balance_due', 'commission_amount', 'commission_reversed_amount'];
const decimalSpecs = Object.freeze({
  per_head_rate: [10, 2], commission_rate: [8, 4],
  ...Object.fromEntries(MONEY.map(key => [key, [12, 2]])),
});

export function exactScaled(value, precision, scale) {
  // A driver must export DECIMAL as strings; accepting JS numbers can silently
  // lose cents before conversion. Do not round, coerce missing values or guess.
  if (typeof value !== 'string' || !/^-?\d+(?:\.\d+)?$/.test(value)) {
    throw new Error('Expected exact DECIMAL string');
  }
  const negative = value.startsWith('-');
  const [whole, fraction = ''] = (negative ? value.slice(1) : value).split('.');
  if (fraction.length > scale) throw new Error('Unexpected decimal scale');
  let n = BigInt(whole) * 10n ** BigInt(scale) + BigInt(fraction.padEnd(scale, '0') || '0');
  if (n >= 10n ** BigInt(precision)) throw new Error('Decimal precision overflow');
  if (negative) n = -n;
  if (n > BigInt(Number.MAX_SAFE_INTEGER) || n < BigInt(Number.MIN_SAFE_INTEGER)) throw new Error('Unsafe D1 integer');
  return Number(n);
}

export function exactDecimal(value, scale) {
  if (!Number.isSafeInteger(value)) throw new Error('Expected safe integer');
  const text = String(Math.abs(value)).padStart(scale + 1, '0');
  return (value < 0 ? '-' : '') + (scale === 0 ? text : text.slice(0, -scale) + '.' + text.slice(-scale));
}

function string(value, field, limit) {
  if (typeof value !== 'string' || value.length === 0 || value.length > limit) throw new Error('Invalid ' + field);
  return value;
}
function optional(value, field, limit) {
  return value === null ? null : string(value, field, limit);
}
function oneOf(value, options, field) {
  if (!options.includes(value)) throw new Error('Unrecognized ' + field);
  return value;
}
function date(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) throw new Error('Invalid event_date');
  const d = new Date(value + 'T00:00:00Z');
  if (!Number.isFinite(d.getTime()) || d.toISOString().slice(0, 10) !== value) throw new Error('Invalid event_date');
  return value;
}
function wholeCount(value) {
  if (!Number.isSafeInteger(value) || value < 0 || value > 4294967295) throw new Error('Invalid guest_count');
  return value;
}

const enumSql = choices => choices.map(x => "'" + x + "'").join(',');
const decimalsSql = Object.entries(decimalSpecs).map(([key, [precision]]) =>
  key + '_scaled INTEGER NOT NULL CHECK (' + key + '_scaled BETWEEN -' + (10 ** precision - 1) + ' AND ' + (10 ** precision - 1) + ')'
).join(',\n');

export const SCHEMA = [
  'CREATE TABLE tenants (id TEXT PRIMARY KEY NOT NULL, currency TEXT NOT NULL) STRICT',
  'CREATE TABLE venues (id TEXT PRIMARY KEY NOT NULL, tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT, UNIQUE(tenant_id,id)) STRICT',
  `CREATE TABLE halls (id TEXT PRIMARY KEY NOT NULL, tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    venue_id TEXT NOT NULL, base_rent_scaled INTEGER NOT NULL CHECK (base_rent_scaled BETWEEN -999999999999 AND 999999999999),
    UNIQUE (tenant_id,id), FOREIGN KEY (tenant_id,venue_id) REFERENCES venues(tenant_id,id) ON DELETE RESTRICT) STRICT`,
  `CREATE TABLE bookings (
    id TEXT PRIMARY KEY NOT NULL, tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    hall_id TEXT NOT NULL, booking_reference TEXT COLLATE NOCASE,
    event_date TEXT NOT NULL, slot_type TEXT NOT NULL CHECK (slot_type IN (${enumSql(SLOTS)})),
    status TEXT NOT NULL CHECK (status IN (${enumSql(STATUSES)})), guest_count INTEGER NOT NULL CHECK (guest_count BETWEEN 0 AND 4294967295),
    ${decimalsSql},
    UNIQUE(tenant_id,id), UNIQUE(tenant_id,booking_reference),
    FOREIGN KEY (tenant_id,hall_id) REFERENCES halls(tenant_id,id) ON DELETE RESTRICT
  ) STRICT`,
  'CREATE INDEX idx_hall_slot_status ON bookings(hall_id,event_date,slot_type,status)',
  'CREATE INDEX bookings_tenant_date ON bookings(tenant_id,event_date)',
  `CREATE TABLE payments (
    id TEXT PRIMARY KEY NOT NULL, tenant_id TEXT NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    booking_id TEXT NOT NULL, amount_scaled INTEGER NOT NULL CHECK (amount_scaled BETWEEN -999999999999 AND 999999999999),
    payment_type TEXT NOT NULL CHECK (payment_type IN (${enumSql(PAYMENT_TYPES)})),
    payment_method TEXT NOT NULL CHECK (payment_method IN (${enumSql(PAYMENT_METHODS)})),
    receipt_no TEXT NOT NULL COLLATE NOCASE UNIQUE, transaction_reference TEXT COLLATE NOCASE,
    UNIQUE(tenant_id,payment_method,transaction_reference),
    FOREIGN KEY (tenant_id,booking_id) REFERENCES bookings(tenant_id,id) ON DELETE RESTRICT
  ) STRICT`,
  'CREATE INDEX payments_tenant_booking ON payments(tenant_id,booking_id)',
];

const ids = (row, names) => Object.fromEntries(names.map(key => [key, string(row[key], key, 36)]));
const mapTenant = row => ({ ...ids(row, ['id']), currency: string(row.currency, 'currency', 10) });
const mapVenue = row => ids(row, ['id', 'tenant_id']);
const mapHall = row => ({ ...ids(row, ['id', 'tenant_id', 'venue_id']), base_rent_scaled: exactScaled(row.base_rent, 12, 2) });
const mapBooking = row => ({
  ...ids(row, ['id', 'tenant_id', 'hall_id']),
  booking_reference: optional(row.booking_reference, 'booking_reference', 40),
  event_date: date(row.event_date),
  slot_type: oneOf(row.slot_type, SLOTS, 'slot_type'),
  status: oneOf(row.status, STATUSES, 'status'),
  guest_count: wholeCount(row.guest_count),
  ...Object.fromEntries(Object.entries(decimalSpecs).map(([key, [precision, scale]]) => [key + '_scaled', exactScaled(row[key], precision, scale)])),
});
const mapPayment = row => ({
  ...ids(row, ['id', 'tenant_id', 'booking_id']),
  amount_scaled: exactScaled(row.amount, 12, 2),
  payment_type: oneOf(row.payment_type, PAYMENT_TYPES, 'payment_type'),
  payment_method: oneOf(row.payment_method, PAYMENT_METHODS, 'payment_method'),
  receipt_no: string(row.receipt_no, 'receipt_no', 60),
  transaction_reference: optional(row.transaction_reference, 'transaction_reference', 100),
});

const TABLE_MAPPERS = Object.freeze({ tenants: mapTenant, venues: mapVenue, halls: mapHall, bookings: mapBooking, payments: mapPayment });

export async function createProjection(db) {
  return db.batch(SCHEMA.map(sql => db.prepare(sql)));
}

export async function importSyntheticProjection(db, fixture) {
  // Fixed table/column names from the source-controlled mapping, values bound.
  // One small all-or-nothing fixture batch; NOT a production bulk importer.
  // A repeated identical import fails rather than mutating historical rows.
  const statements = [];
  for (const [table, mapRow] of Object.entries(TABLE_MAPPERS)) {
    if (!Array.isArray(fixture[table])) throw new Error('Missing fixture table');
    for (const sourceRow of fixture[table]) {
      const row = mapRow(sourceRow);
      const keys = Object.keys(row);
      const sql = 'INSERT INTO ' + table + '(' + keys.join(',') + ') VALUES (' + keys.map(() => '?').join(',') + ')';
      statements.push(db.prepare(sql).bind(...Object.values(row)));
    }
  }
  if (!statements.length) throw new Error('Empty fixture');
  return db.batch(statements);
}
