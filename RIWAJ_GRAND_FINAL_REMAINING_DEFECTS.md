# Riwaj Grand: open work and release gates

This page replaces the December 17 snapshot. Use the checked commit's GitHub
Actions run for verification; an earlier green run is not evidence for a newer
commit. The release branch is not a staging or production deployment.

## Shipped in the release branch

- Transport: fleet and driver registers, dispatch assignment, maintenance
  windows, overnight collision checks, and historical snapshots.
- Travel and hospitality: numbered-room inventory and booking stays, with
  exclusive checkout and explicit release. Legacy free-text records are retained.
- Invitations and printing: immutable, private proof-file revisions, staff
  approval, and authorized download. Production uploads require fail-closed
  scanning; staff approval does not publish the file to customers.
- Clothing and fashion: versioned measurement templates, an internal garment
  catalog and immutable-at-capture garment labels on bookings.
- Buyer marketplace: shortlist comparison, complete filter reset, and package
  selection carried into quote requests.
- Venue booking: cross-date shift overlaps and turnover are checked on both
  read and write paths; individual venue calendars use the venue timezone.
- Vendor pilot: applicant-specific review drafts, verified tenant linkage,
  separate directory visibility, and the existing finite free window enforced
  at sign-in. No billing or outbound notification activation.

See the [vendor operations guide](docs/VENDOR_OPERATIONS_MODULES.md),
[the vendor pilot guide](docs/VENDOR_PILOT.md), and
[release verification](docs/RELEASE_VERIFICATION.md).

## Product decisions, not silent launch blockers

- Automated route optimization, public room stock, customer proof sharing,
  garment pricing/stock, and branch assignment for tenant-wide service
  bookings are not part of the shipped workflows. Keep existing scope and data
  isolation until their business rules are agreed.
- The legacy `digital_contracts` and `dispatch_logs` tables are retained as
  shipped. They do not constitute an electronic-signature or external delivery
  workflow. Do not drop them or begin recording customer messages without
  confirming integration, retention and consent requirements.
- The free-launch and cash-only policies remain unchanged.

## Requires separately authorized infrastructure or access

- On isolated staging: run the upgrade and rollback rehearsal on a protected
  database copy; verify HTTPS, queues, cron, mail, and any intentionally enabled
  WhatsApp integration. Verify the actual production-class ClamAV connection
  and up-to-date definitions.
- Configure and prove off-host, paired database and uploaded-file restoration.
  The local synthetic backup smoke is not an off-host disaster-recovery drill.
- Review perimeter controls, external assessment, and real-host readiness before
  go-live. See the [production checklist](deploy/PRODUCTION_CHECKLIST.md).
