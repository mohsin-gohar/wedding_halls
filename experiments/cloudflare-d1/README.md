# Riwaj Grand: Cloudflare-only database migration, phase 1 (QA experiment)

**Not a release or a migration.** Source baseline is `12cdc9842f17c538985d283d0174aae73f6b7941`.
The existing Hostinger MariaDB must remain authoritative until the entire replacement passes acceptance.
This isolated experiment has no production connection, credentials, migration, data import, API endpoint, or deployment command.

## Compatibility inventory

From the baseline's `app`, `database`, `routes` and `config` PHP source:

- 103 migration files; 111 schema-create call sites (not necessarily 111 distinct live tables).
- 118 transaction API call sites in 45 files and 130 row-lock call sites in 37 files (static textual counts; some may be comments).
- 40 raw query call sites in 19 files.
- The database configuration exposes only the MySQL driver.
- BookingService uses transactions and locks for tenant quota, hall availability, overlapping reservations and receipt writes; ServiceBookingService covers quote award, payments, refunds and payouts similarly.
- The backup/restore commands rely on PDO/MySQL snapshot/DDL semantics, and must be replaced before D1 cutover.

Cloudflare [D1 SQL statements](https://developers.cloudflare.com/d1/sql-api/sql-statements/) reject interactive transaction control. [D1 batch](https://developers.cloudflare.com/d1/worker-api/d1-database/#batch) is atomic; a failed statement rolls back the batch, but a conditional write that affects zero rows is not automatically a failure. [Import/export](https://developers.cloudflare.com/d1/best-practices/import-export-data/) requires converting MySQL syntax/types before importing. [D1 limits](https://developers.cloudflare.com/d1/platform/limits/) constrain storage and query sizes. Hyperdrive connects to an existing external database; it does not satisfy "Cloudflare-only database".

## Local proof of concept

From this directory:

```sh
npm ci
npm test
```

Uses local Miniflare, with a tiny synthetic schema. The test asserts two overlapping reservations submitted concurrently yield exactly one booking plus one payment, a failed payment rolls back the reservation, a foreign tenant/hall fails, and two different tenants can reserve independently. Passed locally after a clean npm ci in Node 24.24.0 on 2027-01-02; npm audit reported zero known vulnerabilities. Miniflare 5 is pinned and its WebSocket dependency is overridden to the patched 8.23.4 release; this experiment does not affect the root dependency lockfile. This is **not** the real booking implementation, a hosted D1 test, or evidence of application compatibility. The prototype uses absolute integer intervals and integer cash values; it does not yet implement shift buffers, subscriptions, holds, cancellation, ledger, auth, or existing historical data.

## Required implementation gates

1. Map all tables, fields, constraints, data counts, storage bytes and engine-dependent SQL. Use a synthetic MariaDB schema/export for conversion development; preserve exact decimal financial values via integer minor units or a justified exact representation. Preserve tenant-scoped references and timestamps. No real customer data in Git.
2. Develop a private authenticated server-side Worker/domain API with D1 binding; do not expose a general-purpose SQL endpoint or put tokens in client code. Keep Laravel role/tenant authorization and native sessions; redesign domain transaction boundaries rather than replacing PDO with an HTTP shim. D1-only storage must account for sessions, cache/jobs and any remaining persistent data too.
3. Migrate booking and quote/availability/hold/expiry paths first. Check exact shift overlap and buffers, quotas, subscription state, authorized tenant ownership; atomically persist booking, cash ledger/receipts/outbox. Ensure status transitions, idempotent retries and refunds preserve invariants. Then migrate customers/vendors/admin/ERP, ancillary data, auth and background tasks. No silent fallbacks to MariaDB.
4. Test D1 migrations and every translated workflow on isolated fixtures; run the current full regression suite with equivalent D1 invariants, compare counts, foreign keys, sums by tenant, balances and receipt identities; adversarial concurrency and failure injection. Repeat on a dedicated hosted D1 QA database with synthetic fixtures and least-privilege credentials after account access is established. Verify limits, billing/free-plan allowance, recovery/restore and performance.
5. Preserve verified encrypted MariaDB backups and restore rehearsal, export only via an approved protected channel, convert/import to isolated production D1, verify parity and protect credentials. Pause real writes during final sync, verify actual deployed code and smoke/auth/payment invariants. If D1 writes have occurred, do not naively revert to stale MariaDB; design and rehearse reconciliation/recovery. Obtain final cutover authorization with exact target, backup, downtime and rollback. Retain prior source until stable verified migration; delete old database only with separate clear confirmation after retention and recovery checks.

No production payment, booking, account, database or environment changes are part of this experiment.

## Phase 2: source inventory and isolated financial projection

Run `node schema-inventory.mjs` to emit a per-migration JSON inventory of literal table references,
precision/scale definitions, and potentially incompatible operations. At the pinned baseline,
103 files include 114 decimal declarations; flags identify 67 foreign-key, 45 alteration,
25 JSON, 9 enum, 9 raw-SQL, 4 driver-branch and 10 data-transform migration files.
These are textual review signals, not counts of effective final schema objects; includes down
methods and possible comments. Dynamic schema calls and implicit foreign keys require manual
review; compare a fresh isolated MariaDB schema, not a guessed SQL dump.

`financial-projection.mjs` maps a **non-PII subset** of real tenant, venue, hall,
booking and payment columns from the original and later hardening migrations
(2026-10-09 core, 2026-10-10 CRM reference, 2026-12-09 payment labels,
2026-12-10 cash integrity, 2026-12-23 restrictive finance FKs,
2026-12-24 commission rates and amounts).
It converts exact source DECIMAL strings to bounded scaled integers and preserves enum states,
tenant-scoped booking/payment references, global receipt uniqueness, cross-tenant foreign
key checks, restrictive finance deletion and historical payment labels. It explicitly refuses
floating numeric input, overflow, excess decimal scale and unknown states instead of rounding.
It retains recorded amounts, does not calculate new prices, and does not assume all historical
negative values were wrong. The small fixture insert is one atomic D1 batch.
No credentials or actual customer data are included.

`npm ci && npm test` on 2027-01-02 passed all four local tests:
migration inventory, exact decimal conversion, five-table synthetic financial projection with
readback/aggregate parity and rollback/uniqueness/association constraints, and concurrent
booking batch proof from phase 1. Audit reported zero known vulnerabilities.
This is a test harness, not a complete schema or a runnable Laravel replacement.
In particular:
- source IDs/user/package references, customer data, timestamps and many other fields,
  real permissions/role/tenant claims, shift windows and bookings workflow still need mapping;
- SQLite NOCASE is ASCII-only and does not replicate MariaDB utf8mb4 Unicode collation.
  Before importing real references, detect collisions according to the source collation and
  explicitly choose compatible equality/normalization; do not silently rewrite reference text.
- Signed historical decimals were preserved in the projection; payment/refund policy and ledger
  invariants need actual domain-service migration tests, not generic import constraints.
- Full schema export, all rows and exact counts/constraints, D1 limit sizing, actual hosted D1
  QA plus complete application integration and recovery testing remain required before cutover.

## Phase 3: exact synthetic engine metadata

The schema-only GitHub workflow is scoped exclusively to this experiment branch and fresh MariaDB 12.3.4 service.
It uses no production secrets, imports no customer data, and snapshots only information_schema
(tables, columns, defaults/types, indexes, FKs, check clauses, triggers).
The branch-local push filter excludes this branch from the normal release CI to save duplicate compute.
**Never merge these experimental workflow changes into the release branch.** No deployment or full-application
test is implied by this schema-only workflow. The actual output is to be verified by CI before conversion.

## Verified phase 3: complete structural DDL proof from real synthetic migrations

GitHub schema-only run [53314106799](https://github.com/mohsin-gohar/wedding_halls/actions/runs/53314106799)
passed on MariaDB 12.3.4 from experiment commit `1e11c7e3bddfcb19816c72cf39acdd74da6a12b2`.
The compressed `schema-snapshot.json.gz` is **metadata only** from the newly migrated isolated CI database.
Decompressed SHA-256: `c1b9567de9eb4faf6602590beca6cab1596421a8e519666f4d2ef27beb09e889`.
104 tables, 1,296 columns, 556 source index-column entries, 205 foreign-key column entries, 42 JSON checks, zero triggers.

`schema-compiler.mjs` maps the pinned metadata into 407 QA DDL statements, preserving table and column names,
primary keys, nullability, 303 named secondary indexes (unique and non-unique), foreign-key columns and
delete/update rules, JSON checks, enum checks, varchar/char length bounds, scaled integers for all 110
actual DECIMAL columns, and recognized defaults. It refuses unknown types, generated columns, unfamiliar
indexes/expressions, unsupported checks and unknown referents rather than silently dropping them.
The clean local Miniflare tests materialized all 104 D1 tables and checked their 1,296 columns/nullability,
PKs, 205 FK column mappings/actions, and 303 secondary indexes with exact column order and uniqueness.
All six experiment tests passed. No real rows were imported.

This is **structural local QA**, not full semantic parity or cutover:
- 641 text columns need source collation parity: the compiler intentionally uses ASCII NOCASE/BINARY as
  local approximations. SQLite and MariaDB differ in Unicode folds, accents, trailing spaces and ordering.
  Validate all unique identifiers with source semantics, implement correct comparison/key normalization
  or explicit reviewed policy, and test collisions and searches before any real import.
- The 133 unsigned-bigint columns are guarded to JS safe integer range, including auto-increment values.
  Verify actual ranges before import; fail rather than truncate. A larger identifier requires a different
  exact representation. Signed integer/domain behavior, temporal defaults and time zone conversions remain
  to be verified. All 110 decimal fields use scaled integers; every read/write and aggregate must convert
  exactly in the application layer, not simply change the driver.
- No status-transition, row-lock, payment/refund/ledger, auth/session/cache/queue, scheduler, media, or
  full data migration is proved by a schema creation test. Build and exercise actual D1 domain services,
  effective persistent-store configuration, synthetic full row roundtrip plus reconciliation and recovery.
- Free D1's account-wide daily read/write caps return errors until 00:00 UTC when exceeded; the current
  Free per-database size cap is 500 MB and Time Travel is seven days. Use hosted synthetic query metadata
  for realistic visit, auth, dashboard, calendar, job and reservation workloads; check effective stores,
  daily headroom, size, latency, quota/API failure behavior and independent backup/restore. Do not exhaust
  the live account on purpose or purchase a plan without approval. User requested a database move,
  not moving the Hostinger web frontend.

## Phase 4: real-schema reservation domain slice (local only)

`booking-domain.mjs` runs against the full phase-3 compiled schema rather than the toy booking tables.
It ports the source `BookingService`, `HallAvailabilityService`, `ShiftWindows` and tenant entitlement/quota
rules for a **limited** path: anonymous/legacy customer inquiries and legacy active Front Desk confirmed
walk-ins, PKR, no package/add-ons, UTC application clock with explicit venue time zone, free-launch
commission and kitchen modules explicitly disabled. Approved per-head/tax/discount values must be
resolved by the trusted server (not client values, not a guessed tax rate), and recorded hall rent is
read and rechecked. Cash is explicit actual receipt only; public inquiries cannot accept cash.

A guarded INSERT rechecks the hall, tenant/venue status, listing, expiry/grace/trial, tenant/role,
monthly combined hall + service booking quota, price, exact saved shift windows/buffer and the
existing HOLD/CONFIRMED conflict set inside the atomic D1 write. A dependent request FK forces
rollback on a zero-row guarded insert; cash receipt and idempotency record are in the same batch.
An additive internal request table binds opaque request key, input fingerprint and trusted actor scope.
Identical concurrent retries return one booking/receipt; changed payload or actor scope rejects.

Eight local tests now pass (previous six plus real-schema domain and shift-rule coverage). Tests
include active guest/customer inquiry, explicit signed-in customer ID, front-desk principal denial,
past date at Karachi midnight, malformed money and overpayment, concurrent overlapping requests,
buffer/FULL_DAY/overnight matching, prior legacy HOLD, public inquiry not blocking another request,
explicit cash vs no cash, duplicate receipt-voucher rollback, same request concurrency and replay
after suspension denial, shared monthly quota including service-booking rows, withdrawn/foreign
venue, unsupported currency, and FK check. Dependency audit remains zero known advisories.

**Do not deploy this as a production booking API.** This is a server-internal QA service, not Laravel
integration or a complete Worker auth boundary. The caller must establish actual session/role and
permissions, rate limits, CSRF, approved pricing and config; dynamic Spatie RBAC and all other staff
roles, KOT, booking-created notifications/audit/outbox, packages, add-ons, hold creation/expiry and
confirmation, payment/cancel/refund/commission transitions, actual metadata/Unicode equality and
data import remain to migrate. The legacy PHP application is unchanged. Test provider failures and
idempotent recovery on actual hosted synthetic D1 before use. No customer data or real payments
were accessed. D1 production cutover remains strictly pending.

## Phase 5: subsequent cash payments and hold expiry, actual D1 schema

`payment-domain.mjs` ports a narrow piece of the real Laravel PaymentService and PaymentController.
It records only physically received positive CASH, exact minor units at the source API's amount ceiling,
on a confirmed PKR booking with zero commission snapshot (billing-disabled scope).
The caller must be an authenticated active legacy front-desk principal with trusted payments.record
permission. Existing booking net receipt history must reconcile to advance_paid and balance_due; a
mismatch fails closed for reconciliation rather than changing historical amounts.
Receipt, exact balance update, audit log and idempotency request are one D1 batch; dependent FKs and
post-write reconciliation force rollback if any required operation does not occur.
Opaque request keys cover retries even without a voucher. Source-style matching legacy cash voucher
replays require same tenant, booking, type and exact amount; changed amount/type/booking are rejected.
A matching existing receipt is returned without changing notes, receipt or balance. Vouchers are
restricted to ASCII in this pilot until source Unicode collation parity is resolved.

`hold-expiry-domain.mjs` ports the UTC scheduler's existing eligibility: only HOLD with non-null
hold_expires_at at or before the trusted clock is cancelled and annotated, with exactly one
BOOKING_HOLD_EXPIRED audit; simultaneous runs cannot duplicate it. A dependent marker rejects an
audit if the actual status update was suppressed. No monetary amounts or receipts are changed and
no refund is implied. Future and indefinite holds remain unchanged. The local function requires an
authorized scheduler context; a production scheduler is not installed.

Ten local Miniflare tests pass (previous eight plus subsequent cash and hold expiry).
Additional tests prove exact cents/final settlement, two competing payments cannot exceed balance,
duplicate voucher and conflicting replay denial, legacy receipt replay, same-key concurrency without a
voucher, actor suspension/replay deny, cross-tenant/customer/invalid amount/type/cancelled/inquiry denial,
fault-injected audit rollback, historical ledger drift fail-closed, expired hold once/no cash mutation,
and hold UPDATE suppression rollback. Dependency audit returns zero known vulnerabilities.

These are still internal QA functions, not the deployed application. No actual cash movement, historical
migration, public endpoints, user accounts, scheduler changes, or production settings. Remaining:
refund/reversal and commission semantics, hold creation/confirmation and other transitions, KOT/outbox,
other finance/ERP services, exact monetary/data adapters for the Laravel UI, actual auth/RBAC and
server-to-server boundary, full import parity, actual hosted synthetic D1 cost/performance/failure and restore.

## Phase 6: private Laravel-to-D1 protocol proof

`bridge-worker.mjs` is a local-QA-only Worker route adapter (no deploy configuration). It exposes
only POST reservation, cash-payment and hold-expiry operations against the compiled D1 schema.
Authenticated callers must supply server-owned actor/permission/pricing claims; the web browser
never receives the signing keys. Runtime-only separate 256-bit backend and scheduler keys authenticate
version/audience/key ID, method, exact path, timestamp, nonce and SHA-256 of the exact request body.
Verification uses WebCrypto HMAC, a short timestamp window, strict request shape, bounded body size,
and an atomic D1 nonce ledger. A fresh envelope with the same operation key is the supported network
retry; the domain's idempotency prevents duplicate money/booking updates. No generic SQL route,
no caller-selected configuration, no error traces, no browser CORS or public endpoint. Invalid
authentication does not incur nonce writes. Unknown outcomes give an unavailable/unconfirmed response.
Before real hosting, add authenticated nonce cleanup after expiry, key rotation, abuse/rate limits
and realistic account-wide quota testing. Do not deploy this local mode.

`bridge-signer.php` is a standalone signing helper, not an activated Laravel client or authenticator.
PHP and JS share a public synthetic vector verified locally; run `php bridge-signer-test.php`
from this directory. Real keys must be entered via an approved secret store and never committed.
The local Worker tests exercise missing/wrong signatures, tampering, stale/future/replay, method/path
and separate scheduler key scope, unexpected shape, oversized body, cross-tenant rejection and
successful signed reservation/cash idempotency with full-schema D1. No remote Worker or real data
created. Full Laravel authentication/permission provider and session data migration, actual pricing
resolution, integration into every domain/portal path, complete imports, capacity/recovery and final
rollout remain pending; not a production database switch.

## Phase 7: metadata-driven full synthetic row migration

`row-migration.mjs` uses the exact pinned schema metadata for every source column; no handwritten
partial field list, no silent defaults, no row replacement. It requires explicit complete table and
row sets and a local-synthetic-only opt-in. DECIMAL must be exported as strings and converted
exactly, integer fields must be canonical safe integer strings within source ranges, dates/timestamps
must be canonical and valid, JSON must parse, enum values must match, text bounds and NULL must
be respected. Unsupported Unicode in unicode_ci columns fails closed; this is not proof of source
collation parity even for all ASCII trailing-space/case cases. No real rows imported.
A small synthetic all-or-nothing batch defers FK checks until commit, then verifies readback and
foreign key integrity. Deliberate orphan fixture tests log an expected SQLite FK failure; assertions
verify no partial insert.

All 104 source tables were populated with one synthetic row each using the real 205 FK mappings
(including cyclic edges). The readback compared **104 rows, 1,296 field values, 110 actual DECIMAL
columns** and exact booking total; NULL handling, malformed dates/JSON, unsafe integers, excess
decimal precision, missing columns, orphan rollback, non-empty target and one-cent reconciliation
drift are tested. Fourteen local tests pass, zero dependency advisories. The bridge stale-time test
uses a 120-second offset to avoid a race at the 60-second acceptance boundary; the actual signature
window remains 60 seconds.

This is a small local fixture, not a bulk production importer. Real row counts, protected data
export and conversion, string/temporal/collation parity, larger batches with dependency ordering,
checksums/reconciliation across all actual financial rows, auto-generated ID continuity, storage
and daily read/write budget, and independent restore still require dedicated work before cutover.

## Phase 8: private post-authentication permission decision

The signed QA-only Worker exposes a narrowly shaped `/internal/v1/authorize-principal`
endpoint, which returns **only** an allow/deny decision, never a user record.
The caller must already have authenticated the user, completed applicable MFA, and
resolved authoritative resource/tenant/branch identifiers server-side. The endpoint
is not itself a login, token verifier, password provider, MFA handler or session store.

The catalog is generated from the exact Laravel `PermissionMatrix`:
`php generate-permission-catalog.php | cmp - permission-catalog.mjs`.
The actual D1 schema is queried in one statement, with active/non-deleted account,
exact tenant and branch ownership, active tenant/location, subscription and three-day
UTC grace eligibility; known legacy roles use the matrix exclusively, while unknown
custom roles require actual web-guard Spatie permissions via direct or role grants.
Revocation takes effect on the next decision, and foreign model types/guards do
not grant permissions. This deliberately conservative slice denies mixed customer/
admin assignments, platform scope to tenant users, tenant scope to platform accounts,
unknown subscription statuses, and customer permissions. No legacy authorization
is relaxed, no credential or private account field is returned, and provider errors
are unavailable rather than a permission grant.

`principal-client.php` is an off-by-default PHP adapter with an injected QA transport,
a fresh signed nonce and strict fail-closed response shape. Run
`php principal-client-test.php` and `php bridge-signer-test.php` alongside `npm test`.
This adapter is **not wired into Laravel middleware**. The existing booking/payment
ports still independently enforce narrow legacy actor checks. The full session and
credential provider (password hashes, MFA, resets/remember cookies, throttles, API
tokens), role-family and all resource-specific policies, atomic authorization at
write boundaries, web guards, cache and jobs require further implementation and
equivalent acceptance tests. No live database switch or remote provider is implied.

## Phase 9: encrypted session persistence QA slice

Source baseline uses Laravel `SESSION_DRIVER=database`, a default 120-minute
idle lifetime, `SESSION_ENCRYPT=false` by default, and native regenerate/invalidate
during login, signup, MFA/account guards and logout. The QA service is **not enabled
in Laravel** and does not replace, read or migrate existing session rows.

The private `/internal/v1/session` route requires separate local QA enablement
and an independent runtime session signing key. The PHP adapter also requires
distinct indexing and encryption keys: HMAC-SHA256 indexes opaque 40-character
Laravel-style identifiers without transmitting the raw ID; AES-256-GCM encrypts
session payload on the backend, authenticating the opaque ID and version as AAD.
Only ciphertext, revision, expiry, and revocation marker reach the QA D1 store;
no user identity, password, MFA secret or browser token is logged or returned in
plaintext. Limit: 8,000 plaintext bytes, 7,200-second idle expiry from create/write.
Read is not touch; CAS write rejects stale versions. Atomic rotation consumes the
old row and inserts a fresh unused ID using a unique operation marker; collision
rolls back old revocation. Revoked/expired IDs cannot be reused and provider
failure raises an unavailable/unknown-outcome error, not an empty logged-out session.

Test with `npm test` and `php session-client-test.php`. The Worker tests use
local Miniflare only; PHP crypto and adapter contract use a synthetic injected
transport, not a live PHP/Laravel session integration. This is a dedicated QA
table, not a production migration of Laravel's native `sessions` table.
Native session handler/store integration still must implement request locking,
fresh-ID generation, authentication/MFA serialization, CSRF, login/logout cookie
handoff, account-wide revocation, concurrent logout-versus-regeneration ordering,
key rotation and safe expiry/tombstone/nonce retention/cleanup under D1 capacity.
The store keeps tombstones in QA; no automatic purge is enabled. Do not turn
this on or use it as a substitute for application testing.

## Phase 10: real Laravel request boundary (QA only)

The existing read-only listing-inquiry inbox now has one additional optional
D1 authorization decision, after native authentication, active tenant/staff,
permission, and requested hall ownership checks. This is a real application
route, not another stand-alone demo. It remains disabled by default
(`config/d1_qa.php`), and even if enabled can only run in Laravel's testing
environment against a literal loopback origin. Enabled QA requests additionally
require an enrolled MFA account and matching verified-session user ID, and
send only signed server-derived user/tenant IDs, tenant scope and the fixed
`leads.view` permission. No branch-restricted user can reach the tenant-wide
inquiry inbox. Query-string overrides, unsigned/remote origins, redirects,
malformed or unavailable responses and denied decisions cannot grant access.
Native MariaDB policy is not replaced, nor are any reads or writes migrated.

The isolated branch-only Laravel workflow runs real feature tests on disposable
MariaDB with injected synthetic HTTP responses, including native default path,
authenticated scoped decision, MFA and cross-tenant/branch denials, response
validation and provider timeout. This does not test an actual hosted Worker;
the prior Miniflare and PHP contract tests remain separate. The native
session provider, revocation/locking and all other domain migration work remain
open. No production deployment or switch is implied. Do not merge branch-only
workflow filters or enable experimental configuration on a live site.

## Phase 11: actual public search read replacement (QA)

The public MCP `search_venues` tool can now read a typed D1 public projection
instead of the native Hall query, **only in testing**, explicitly disabled by
default. The Laravel adapter validates an exact, bounded response, constructs
listing URLs locally and returns the original structured result shape. It signs
only the two normalized public filters to literal loopback and fails with the
existing generic MCP error on provider failure, invalid shape, private extra
fields, unsupported input or nonlocal endpoint. There is no native fallback
when the QA path is enabled.

The actual D1 compiled-schema query enforces active listed hall, active
same-tenant venue, approved active tenant, marketplace opt-in, active/trial/grace
status and inclusive UTC paid/grace/trial boundaries from the source scopes.
Only public name, slug, tagline, description, city and integer capacities are
selected; no contact, booking, financial, customer or owner fields. The
restricted QA subset is intentionally **not** a full MariaDB collation port:
only simple ASCII filter terms, bounded printable ASCII fields, distinct
case-folded names and at most 100 eligible candidates are accepted. It rejects
wildcards, Unicode, oversized or ambiguous datasets, rather than silently
truncating/guessing matches. Search/filter before limiting to ten. Production
conversion still needs exact source Unicode, wildcard and ordering semantics,
larger dataset query plan/capacity, concurrency and remote D1 parity.

Synthetic local D1 tests include both grace/trial boundary instants, locked,
inactive, withdrawn, opted-out and cross-tenant records; native MariaDB feature
tests use the same core fixture for expected parity. Laravel also tests the
actual MCP route's opt-in response using injected signed HTTP contract fixtures,
native default path, wrong shape/data/timeout and unsupported input. No live
provider, production data, application DB switch, or deployment is implied.

## Phase 12: real guest inquiry transactional QA write

The actual hall-page Livewire `submitInquiry` action has a disabled-by-default,
testing-only guest write adapter. Native rate limiting, form validation and fresh
direct-link eligibility remain first (marketplace opt-out does not block direct
inquiries). The QA adapter requires literal loopback, guest context, UTC, reserved
.test email if present, and independent runtime request-signing and session-scope
keys. It sends a locked random request key, opaque HMAC session scope, server
resolved hall/tenant, synthetic validated form fields and normalized first/last
touch attribution from the native service. The request key survives uncertain
outcomes and rotates only on success. On a malformed response or provider failure
the form stays intact and does not claim success or fall back to native writes.
Platform metrics cache invalidation is retained after confirmed save.

The D1 actual-schema service rechecks direct-link hall/venue/tenant eligibility
inside the write batch, creates NEW BOOKING-purpose listing inquiry (not a
booking), VENDOR_INQUIRY attribution and LISTING_INQUIRY audit, and requires
dependent FK-backed idempotency receipt for all three records. A concurrent
same-scope same-fingerprint request returns the same prior ID; mismatched
payload/scope, withdrawn/expired or foreign hall, and injected audit failure
cannot create partial rows. Signed response contains only saved, inquiry ID
and replay indicator. Guest-only local QA, no real contact data or payment.
Page mount, throttles, session and non-inquiry behavior still use native
Laravel; this is not a database switch or full write-domain parity. Real
production requires credential/secret/key lifecycle, privacy-preserving
idempotency, request/receipt retention and capacity, actual hosted D1 tests,
authenticated caller support, queue/cache/session migration and full application
verification. No deployment.
