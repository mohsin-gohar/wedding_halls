# Vendor operations modules

The category workspace links eligible vendor staff to the relevant module. The
new modules augment existing per-booking records and do not change cash-only
settlement, subscription policy, or existing customer-visible listings.

- **Transport — Fleet & Dispatch:** Keep the existing fleet and driver rosters,
  archive inactive assets, and schedule a vehicle and driver against an accepted,
  confirmed, or in-progress service booking. Time is entered in the tenant
  timezone. Overlaps for either resource are denied; past or cancelled dispatch
  details keep their snapshots. This is dispatch scheduling, not automated route
  optimization or maintenance planning.
- **Travel and hospitality — Room Inventory:** Track numbered rooms by property.
  Link a stay to an existing booking and record checkout as the first free day.
  An assigned room cannot take overlapping stays. Release cancellations through
  the inventory desk; existing free-text reservations are left intact. See
  [Room Inventory](ROOM_INVENTORY.md).
- **Invitations and printing — Design proof files:** Create a Design proof record
  inside a booking. Upload PDF, PNG, or JPEG files up to 10 MB; revisions are
  private, downloadable by authorized vendor staff, and never overwritten.
  Only the latest revision can receive a new staff approval; an earlier approval
  stays visible until superseded. Production uploads require enabled fail-closed
  ClamAV and local temporary upload storage. No customer proof publication is
  implied by staff approval. Include the private proof files in backup/restore.
- **Clothing and fashion — Measurement Templates:** Publish reusable optional or
  required measurement fields in centimeters or inches. Capture values against a
  booking, preserving its template version and units even after template changes.
  Templates can be archived/restored; old fitting records are not modified.

All workflows are tenant-scoped. Room, dispatch, proof files, and measurement
capture do not expose tenant-wide records to branch-scoped staff while service
bookings lack branch assignment. No data is backfilled from informal legacy
labels into authoritative inventory, dispatch, or proof workflow records.
