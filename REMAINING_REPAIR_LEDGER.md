# REMAINING_REPAIR_LEDGER

**Branch:** `fix/riwaj-grand-remaining-completion-20261210` · Base `d856e1a` · Date 2026-12-10 · No commits/pushes/deploys.

| File | Defect / gap | Repair | Tests | Result |
|---|---|---|---|---|
| `database/migrations/2026_12_25_000001_add_category_workflow_fields_to_service_bookings.php` (new) | Vendor category ERP had no operational state (stage/assignee/schedule) | Additive columns + tenant/stage index | CategoryWorkflowTest (migrate:fresh) | PASS |
| `app/Support/CategoryWorkflows.php` (new) | Only 5 read-only dashboards; other categories had nothing specific | 13 category-specific workflow definitions (stages/labels/fields/deliverables); halls excluded | CategoryWorkflowTest | PASS |
| `app/Services/CategoryWorkflowService.php` (new) | No server-side category operations engine | Forward-only transitions, tenant isolation, permission check, row locks, audit log | CategoryWorkflowTest | PASS |
| `app/Livewire/VendorCategoryOperations.php` + view + `routes/web.php` + `app.blade.php` (new/modified) | No operational UI for vendor categories | Operations board (queue, stage, assignee, schedule) + route + sidebar | CategoryWorkflowTest | PASS |
| `app/Models/ServiceBooking.php` | No fillable/casts/relation for new operational fields | Added `workflow_stage`, `assigned_user_id`, `scheduled_at`, `assignedStaff()` | CategoryWorkflowTest | PASS |
| `database/migrations/2026_12_25_000002_create_vendor_favorites.php` (new) | No customer vendor shortlist | Unique (customer_id, tenant_id) favorites table | VendorFavoritesTest | PASS |
| `app/Models/VendorFavorite.php` (new) | No favorites model | Toggle/isFavorite with existence check | VendorFavoritesTest | PASS |
| `app/Livewire/FavoriteVendorButton.php` + view (new) | No save action on marketplace/profile | Toggle button, customer-only, guests get sign-in link | VendorFavoritesTest | PASS |
| `app/Livewire/CustomerFavorites.php` + view + route (new) | No private favorites page | Customer-scoped list + remove | VendorFavoritesTest | PASS |
| `resources/views/livewire/public-vendors.blade.php`, `public-vendor-profile.blade.php`, `components/layouts/public.blade.php` | No favorites entry points | Buttons + Saved Vendors link | VendorFavoritesTest | PASS |

## Not repaired (honest)
- Category ERP depth: per-category bespoke modules (fleet vehicles/drivers, equipment serial/damage, print production, tailoring, bakery production, hospitality reservations, event-services assignments) are not implemented; the shared workflow engine covers stage/assignee/schedule only.
- Availability filter, vendor comparison, multi-vendor selection UI, customer multi-function workspace, referrals/UTM, proration, remaining entitlements, hall commission withholding (owner policy), sitemap/footer legal links.
- External infrastructure (domain, staging, SMTP, WhatsApp, Redis, ClamAV, monitoring, backups, pentest, load test, Docker, Lighthouse).
