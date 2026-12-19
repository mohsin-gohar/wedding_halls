# Vendor operations modules

The category workspace links eligible vendor staff to the relevant module. The
new modules augment existing per-booking records and do not change cash-only
settlement, subscription policy, or existing customer-visible listings.

- **Transport — Fleet & Dispatch:** Keep the existing fleet and driver rosters,
  archive inactive assets, and schedule a vehicle and driver against an accepted,
  confirmed, or in-progress service booking. Time is entered in the tenant
  timezone. Overlaps for either resource are denied; past or cancelled dispatch
  details keep their snapshots. Schedule or cancel maintenance windows in the
  same roster: a vehicle's booked dispatch and maintenance cannot overlap.
  This does not calculate routes or track parts.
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
  Use **Garment catalog** to maintain internal garment names and reference codes.
  Codes do not change after creation. Select a catalog entry during measurement
  capture to save its name and code on the booking. Catalog edits and
  archival do not rewrite old fittings. The catalog is not a price list or
  customer-facing stock system.

All workflows are tenant-scoped. Room, dispatch, proof files, and measurement
capture do not expose tenant-wide records to branch-scoped staff while service
bookings lack branch assignment. No data is backfilled from informal legacy
labels into authoritative inventory, dispatch, or proof workflow records.
