# Riwaj Grand release verification

Riwaj Grand is a Laravel/Livewire monolith. The public marketplace, customer
workspace, vendor operations, and platform admin share the same domain services
and MySQL database. Do not assume a public page working proves its authenticated
flows or tenant boundaries. The [production checklist](../deploy/PRODUCTION_CHECKLIST.md)
remains the source of truth for go-live.

## Where to verify each journey

| Journey | Entry points and ownership | Regression evidence |
| --- | --- | --- |
| Discover a hall | Home search, PublicVenues, HallAvailabilityService | Browser venue search, HallListingContractTest, PublicBookingHardeningRegressionTest |
| Reserve a hall | Calendar and API, BookingService, shared reservation lock | BookingConcurrencyTest, BookingHoldExpiryTest |
| Get quotes and book a vendor | Customer requests and vendor quote board, v1 RFQ endpoints, ServiceBookingService | RFQApiWorkflowTest, RfqAwardConcurrencyTest, CategoryOperationRecordsTest |
| Record and reconcile cash | Staff payment authorization, verified service payments, vendor finance and ledger | CashOnlyPaymentTest, ServiceSettlementIntegrityTest, ServicePaymentOverpaymentHardeningTest, FreeLaunchNoCommissionPolicyTest |
| Upload vendor documents or media | Livewire submission, ClamAvClean, private temporary files | VendorRecruitmentTest, FileUploadSecurityTest, ClamAvDaemonTransportTest |
| Operate and recover | Readiness endpoint, scheduler, queue, database and storage restore scripts | ProductionReadinessEndpointTest, BackupAndDisasterRecoveryTest, deploy smoke and restore drills |

The home hero is illustrative editorial artwork, not a photo of a listed
venue. Responsive WebP variants are served from the application so the
hero does not depend on an external image service. The branded Latin and Urdu fonts are
self-hosted through [Fontsource](https://fontsource.org/docs/getting-started/install),
with their licenses under public/licenses. If the stock photo provider is
unreachable, the browser uses an abstract fallback, not a different
venue's photograph.

## Verification sequence

1. Build assets, run lint and the focused tests, then run the full Laravel
   suite. SQLite is a portable regression check; it is not evidence for
   MySQL-only constraints, concurrency, or deployment.
2. Require the candidate SHA's own GitHub Actions results for static gates,
   MySQL, and Playwright. Do not reuse a previous commit's green result.
3. On isolated staging with separate database, storage and credentials, take
   the hosting-specific path from [Production Operations](../deploy/PRODUCTION_OPERATIONS.md).
   For an upgrade, rehearse migration and rollback on a protected copy with
   the real migration history. Verify the database and the matching file
   archive can both be restored; do not restore into the live environment.
4. Exercise all three roles with staging test accounts. Confirm a hall hold
   cannot overlap, a vendor bid can be awarded once, a cash submission remains
   pending until staff verify it, and a vendor cannot act on another tenant's
   records. Verify HTTPS, health probes, workers, mail and any intentionally
   enabled integrations, and validate the actual [ClamAV](../RIWAJ_GRAND_FINAL_CLAMAV_VERIFICATION.md)
   setup before enabling uploads that rely on it.

Run the local backup safety smoke with
`bash tests/Operations/backup-safety.sh` on Linux with age and flock. It
checks backup locking, exact-archive checksums, and data round trips using
synthetic files. MySQL, Docker and remote copy are test doubles in that
smoke; it does not replace the staging/off-site restore drill.

Keep the [free-launch policy](../WORLDWIDE_FREE_LAUNCH_POLICY.md) and cash-only
behavior unchanged. Per-booking ERP records already exist; reusable fleet and
driver masters, room inventory, proof-file versioning, and measurement
templates are separate product decisions. Do not delete contract or dispatch
tables without checking whether an existing deployment or integration uses
them.
