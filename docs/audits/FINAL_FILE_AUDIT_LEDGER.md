# FINAL FILE AUDIT LEDGER - Reconciliation

**Date:** 2026-12-07
**Branch:** audit/riwaj-grand-repair-20261126
**HEAD:** e332a2d2bc9e6aa0298994b8321a7f6cef3439fd
**Canonical inventory source:** `git ls-files` (tracked files in index; also verified `git ls-tree -r HEAD` = 665)

## 1. Reconciliation of contradictory counts

| Source | Claims | Reality |
|---|---|---|
| `TRUE_FILE_BY_FILE_REVIEW_MATRIX.csv` | 595 rows; FULLY READ **367**; PARTIAL 8; REVIEWED 1; INVENTORY ONLY 219 | Valid per-file ledger, but covers **595** files, **not** every tracked file; inventory counts refer to 595 at authoring time |
| `EXHAUSTIVE_REPOSITORY_AUDIT.md` | FULLY READ 96; PARTIAL 24; INVENTORY ONLY 475 of 595; total tracked 628 (2026-12-01 @ 149a685) | Superseded; actual tracked now **665** |
| `ACCURATE_COMPLETION_SCORECARD.md` | FULLY READ 96 / 595; PARTIAL 24; INVENTORY ONLY 475; total 595 (2026-12-01 @ 149a685) | Superseded; conflicts with CSV's FULLY READ 367; actual tracked now **665** |
| Owner/reported figures | **367** vs **96** fully read | **367** appears as `full_read=yes`/FULLY READ count in current CSV; **96** appears in stale scorecards; neither equals verified current coverage |
| `COMPLETE_FILE_REVIEW_MATRIX.csv` | Directory-level + appended per-file entries; statuses PARTIAL/REVIEWED | Supplementary, NOT a complete per-file ledger; NOT a separate competing total |

### Single canonical counts (recomputed from disk + Git, this session)

- **Tracked files (git ls-files / ls-tree HEAD):** 665
- **Ledger-covered tracked files:** 595 of 665
- **Tracked but NOT in ledger:** 70
- **Stale ledger entries (no longer tracked):** 0
- **Four removed QA scripts (tracked in HEAD, deleted in working tree, unstaged):** qa_tmp_bootstrap.php, qa_tmp_ids.php, qa_tmp_login_probe.mjs, qa_tmp_walk.mjs
- **Uncommitted modifications:** 1
- **Uncommitted deletions:** 4
- **Untracked files:** 1 (not part of the 665 tracked count; NOTE `start-mysql.bat` local helper)

**Nothing here claims 100% file review.** Prior-ledger REVIEWED/FULLY READ statuses are *claims recorded in the repo's own ledger*, reconciled against real inventory; they are not re-verified reads performed in this session unless noted.

## 2. Status breakdown (current tracked inventory, reconciled)

| Status | Count |
|---|---|
| NOT_REVIEWED | 289 |
| REVIEWED | 376 |
| **TOTAL** | **665** |

## 3. Category breakdown

| Category | Count | Kind |
|---|---|---|
| binary-image | 8 | binary metadata inspection |
| ci-or-compose | 2 | CI/compose |
| command | 3 | source |
| config-or-data | 5 | config/data |
| config-template | 6 | config |
| controller | 9 | source |
| data | 2 | data |
| dependency-lock | 1 | dependency |
| documentation | 106 | docs |
| factory | 1 | factory |
| frontend-source | 9 | frontend source |
| frontend-style | 1 | style |
| livewire-component | 61 | source |
| middleware | 11 | source |
| migration | 77 | migration |
| model | 63 | source |
| other | 4 | other |
| php-source | 114 | source |
| policy | 8 | source |
| pwa-manifest | 1 | PWA |
| repo-metadata | 5 | repo metadata |
| route | 3 | route |
| runtime-cache | 11 | generated |
| seeder | 6 | seeder |
| service | 10 | source |
| shell-script | 7 | script |
| support | 8 | source |
| test | 119 | test source |
| vector-image | 2 | source asset |
| web-config | 2 | web config |

## 4. Completion scorecard (honest, per category)

| Category | % | Completed | Remaining | Blockers | Evidence |
|---|---|---|---|---|---|
| Application functionality | see tests | Core Laravel/Livewire app; domain + QA releases on branch | Full exhaustive per-file re-read not re-done this session | None for local; owner for production | Focused + Feature + Security test runs |
| Backend implementation | partial | 29-file domain commit; e332a2d vendor-service fix; security hardening verified | Remaining defects in unreviewed files | None local | PHPUnit runs |
| Database integrity | partial | Fresh migration + test DB; cash-only intact | Concurrency full-suite re-run pending result | None local | MySQL 8.4.9 |
| Security | partial | Zero-trust suite green; PHP lint clean | Framework advisory patch availability | None local | Focused zero-trust suite 114 passed |
| Frontend functionality | partial | Playwright config + 2 specs; Vite build check | Broader Playwright runtime | Browsers/driver availability local | npm audit 0 |
| Automated testing | see Feature/Security | Full Feature run in progress/result + focused + Pint + audits | Full Feature result pending | None local | This session outputs |
| MySQL 8 integration | partial | MySQL 8.4.9 connected; migrations DB populated | Full Feature result pending | None | db:show |
| Cross-browser verification | blocked | Playwright projects configured | Not run here | Browser drivers / runtime | package.json |
| Deployment readiness | blocked | Dockerfile + compose reviewed in ledger; config checks | Live Hostinger verification; domain blocked | Hostinger creds/domain; Docker absent | Local checks only |
| File-by-file audit | 56.5%* | 368 reviewed + 8 partial in prior ledger of 665 | 289 unreviewed/partial | None | Recomputed |

\*Prior-ledger claims reconciled to current inventory; NOT re-read this session.

## 5. Full per-file matrix

| Path | Category | Status | Prior | Risk | Findings | Required | Test evidence |
|---|---|---|---|---|---|---|---|
| .dockerignore | repo-metadata | NOT_REVIEWED |  | unknown |  | Review required |  |
| .editorconfig | repo-metadata | NOT_REVIEWED |  | unknown |  | Review required |  |
| .env.example | config-template | NOT_REVIEWED |  | unknown |  | Review required |  |
| .env.production.example | config-template | NOT_REVIEWED |  | unknown |  | Review required |  |
| .gitattributes | repo-metadata | NOT_REVIEWED |  | unknown |  | Review required |  |
| .github/workflows/ci.yml | ci-or-compose | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| .gitignore | repo-metadata | NOT_REVIEWED |  | unknown |  | Review required |  |
| .htaccess | web-config | NOT_REVIEWED |  | unknown |  | Review required |  |
| ACCURATE_COMPLETION_SCORECARD.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| API_DOCUMENTATION.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| app/Concerns/GuardsCashOnlyMethod.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Console/Commands/CheckSubscriptionExpiry.php | command | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Console/Commands/ExpireBookingHolds.php | command | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| app/Console/Commands/HostingerDeployCommand.php | command | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Events/BookingCreatedEvent.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| app/Events/ServiceBookingCreatedEvent.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| app/Exceptions/ServiceBookingException.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Exceptions/SlotAlreadyBookedException.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| app/Http/Controllers/Api/ApiController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/Api/BookingController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/Api/PaymentController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/Api/ServiceBookingController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/ApiTokenController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/Controller.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/DocumentController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/ReportExportController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Controllers/WhatsAppWebhookController.php | controller | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/AuthenticateApiToken.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/EnsureActiveAccount.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/EnsurePortalRole.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/EnsureSubscriptionActive.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/EnsureSuperAdmin.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/EnsureTenantStaff.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/ForceHttps.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/RequirePortalPermission.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/ResolveTenantBrand.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/SecurityHeaders.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Http/Middleware/TwoFactorAuth.php | middleware | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/AdminCategoryManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/AdminDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/AttendanceCalendar.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/ForgotPassword.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/Login.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/Register.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/ResetPassword.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/TwoFactorAuthComponent.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Auth/VerifyEmail.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/BeautyBridalDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CalendarShiftGrid.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CatererDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CustomerDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CustomerEventWorkspace.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CustomerLogin.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/CustomerRegister.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/Dashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/DecoratorDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/DirectBooking.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/ExpenseTracker.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/FloorPlanDesigner.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/HallChat.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/HallMediaManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/HallReviews.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/InventoryTracker.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/KitchenKotBoard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/NotificationCenter.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PackageManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PhotographerDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicAbout.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicAvailabilityChecker.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicChatWidget.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicContact.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicFaqs.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicGallery.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicGuestRsvp.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicHallDetails.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicMarketplace.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicMenus.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicPolicies.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicServices.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicVendorProfile.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicVendors.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/PublicVenues.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/StaffAttendance.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/StaffManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/StaffPayroll.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/SupportCenter.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/UtilityFuelTracker.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorBookingsBoard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorFinanceBoard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorLocationsManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorPortfolioManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorQuoteRequest.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorQuotesBoard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VendorServicesManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/VenueChatWidget.php | livewire-component | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| app/Livewire/WalkInBookingModal.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/WeddingPlannerDashboard.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/WhatsAppRsvpManager.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Livewire/WhiteLabelSite.php | livewire-component | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ApiToken.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/AttendanceCorrection.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/AttendanceHoliday.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/AuditLog.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Booking.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/CarFleet.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ContactInquiry.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/CustomerEvent.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/CustomerEventTask.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/CustomerEventVendor.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/DigitalContract.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/DispatchLog.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Expense.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/FloorPlan.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/GuestRsvp.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Hall.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/HallChatMessage.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/HallView.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/HallWishlist.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/InventoryItem.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/InventoryLog.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/KitchenKot.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ListingInquiry.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/MenuItem.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Notification.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Package.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PageVisit.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Payment.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PayrollPolicy.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PhotographerPackage.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PlatformSetting.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PlatformTask.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ProcessedWebhookMessage.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/PurchaseOrder.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Review.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/RFQ.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/RFQBid.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/RfqTarget.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ServiceBooking.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ServicePayment.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/ShiftDefinition.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/StaffAttendance.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/StaffLeave.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/StaffPayroll.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/SubscriptionPayment.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/SubscriptionPlan.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/SupportTicket.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Tenant.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/TicketMessage.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/User.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/UtilityLog.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorAvailability.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorCategory.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorDocument.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorLocation.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorPackage.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorPayout.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorPortfolioMedia.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorService.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VendorWallet.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/Venue.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/VenueShift.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Models/WalletTransaction.php | model | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/BookingPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/RFQBidPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/RFQPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/ServiceBookingPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/VendorDocumentPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/VendorPayoutPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/VendorPolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Policies/VendorServicePolicy.php | policy | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Providers/AppServiceProvider.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/BookingService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/DispatchService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/ExpenseCorrectionService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/HallAvailabilityService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/KitchenOrderService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/NotificationService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/PaymentService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/PlatformAnalyticsService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/ServiceBookingService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Services/SubscriptionService.php | service | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/CalendarWindow.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/CashOnlyPayments.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/Media.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/PermissionMatrix.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/PlatformMetrics.php | support | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| app/Support/ShiftWindows.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/TenantAccess.php | support | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| app/Support/TenantBrand.php | support | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| artisan | other | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| bootstrap/app.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| bootstrap/cache/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| bootstrap/providers.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| BUSINESS_MODULE_COMPLETION_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| CASH_ONLY_PAYMENTS.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| COMPLETE_FILE_REVIEW_MATRIX.csv | data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| COMPLETE_REPOSITORY_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| composer.json | config-or-data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| composer.lock | dependency-lock | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| config/app.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/auth.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/booking.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/cache.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/cors.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/database.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/filesystems.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/hall.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/livewire.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/logging.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/mail.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/permission.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/platform.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/queue.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/rate-limits.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/services.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/session.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| config/view.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| CONSOLIDATED_TODO.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| database/.gitignore | repo-metadata | NOT_REVIEWED |  | unknown |  | Review required |  |
| database/factories/UserFactory.php | factory | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/0001_01_01_000000_create_users_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/0001_01_01_000001_create_cache_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/0001_01_01_000002_create_jobs_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000001_create_tenants_and_venues_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000002_create_packages_and_menu_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000003_create_bookings_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000004_create_payments_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000005_create_kitchen_kots_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000006_create_utility_logs_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000007_create_guest_rsvps_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000008_create_floor_plans_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_000009_add_media_to_halls_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_09_135656_create_permission_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_10_000001_enhance_tenants_and_bookings_for_saas.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_10_000002_add_booking_reference_to_bookings_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_10_000003_create_saas_subscription_and_erp_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_10_000004_add_services_and_details_to_halls_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_11_000001_create_erp_modules_and_automation_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_11_000002_add_hall_slug_to_halls_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_15_000001_add_location_to_venues_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_002620_create_hall_views_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_002621_create_hall_wishlists_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_002622_create_page_visits_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_002623_add_analytics_and_crm_fields_to_users_and_bookings.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_002624_create_platform_tasks_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_17_003500_make_booking_id_nullable_in_utility_logs_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_18_000001_relax_unique_constraint_on_bookings_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_18_000002_create_contact_inquiries_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_18_000003_add_staff_salary_and_archiving_to_users_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_24_000001_add_performance_indexes_to_core_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_24_000002_create_reviews_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_28_000001_add_booking_foreign_key_indexes.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_10_29_000001_create_hall_chat_messages_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_06_000001_create_notifications_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_16_000001_create_attendance_holidays_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_16_000002_create_payroll_policies_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_16_000003_add_payroll_breakdown_to_staff_payrolls_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_17_000001_attendance_corrections_and_shift_flags.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_17_000002_agency_property_listings.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_17_120000_salary_source_shift_windows_and_hold_expiry.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_17_130000_link_wage_expenses_to_payroll.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_17_160000_add_listing_columns_to_halls_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000001_create_subscription_plans.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000002_create_tenant_enhancements.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000004_create_vendor_wallets.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000005_create_shift_scheduling.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000006_create_unified_cart.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000007_create_catering_menu.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000008_create_photography_car_fleets.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000009_create_rfq_contract_dispatch.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_000010_enhanced_tenants.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_20_mixed_shift_definitions.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_26_000001_add_expense_void_metadata.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_11_26_000002_link_utility_logs_to_expenses.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_01_000001_create_vendor_ecosystem_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_01_000002_create_service_booking_and_finance_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_01_000003_create_workspace_support_review_tables.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_05_000001_create_api_tokens_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_06_000001_create_vendor_locations_and_harden_references.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_07_000001_add_two_factor_columns_to_users_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_07_000002_add_service_bookings_customer_event_foreign_key.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_08_000001_add_hierarchy_and_seo_to_vendor_categories.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_09_000001_add_notification_preferences_to_users_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_09_000002_add_processed_at_to_vendor_payouts_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_09_000003_harden_payment_webhook_idempotency.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_10_000001_cash_only_financial_integrity.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_11_000001_default_new_financial_methods_to_cash.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_11_000002_create_processed_webhook_messages_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_11_000003_add_min_guest_count_to_menu_items.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_20_000001_add_trial_ends_at_to_tenants.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_20_000002_add_unique_kot_booking_index_if_clean.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_21_000001_add_unique_service_payment_submission_index.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_22_000001_add_service_booking_to_vendor_payouts.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_22_000002_add_expense_corrections.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_22_000003_backfill_utility_expense_links.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_23_000001_harden_financial_foreign_keys_and_unique_indexes.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/migrations/2026_12_24_000001_add_sms_consent_to_users_table.php | migration | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/AnalyticsDataSeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/DatabaseSeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/DemoVenuesSeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/PermissionMatrixSeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/VendorCategorySeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| database/seeders/VendorEcosystemSeeder.php | seeder | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| DATABASE_AND_FINANCIAL_INTEGRITY_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/backup-docker.sh | shell-script | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| deploy/Caddyfile | other | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/deploy.sh | shell-script | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| deploy/DEPLOYMENT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/nginx.conf | config-template | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/nginx-riwaj-grand.conf | config-template | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/php-production.ini | other | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/PRODUCTION_CHECKLIST.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/PRODUCTION_OPERATIONS.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/production-smoke.sh | shell-script | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| deploy/restore-drill.sh | shell-script | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| deploy/restore-storage-drill.sh | shell-script | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/SCALING.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy/supervisor.conf | config-template | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| deploy/supervisor-riwaj-grand-worker.conf | config-template | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| deploy-hostinger.sh | shell-script | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| DEPLOYMENT_RUNBOOK.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| docker/entrypoint.sh | shell-script | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| docker-compose.yml | ci-or-compose | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| Dockerfile | other | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| DOCS_STATUS.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| EXHAUSTIVE_REPOSITORY_AUDIT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| FILE_BY_FILE_REVIEW_MATRIX.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| FINAL_ACCEPTANCE_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| FINAL_RELEASE_CHECKLIST.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| FINAL_REPOSITORY_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| HOSTINGER_DEPLOYMENT_GUIDE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| IMPLEMENTATION_COMPLETION_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| package.json | config-or-data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| package-lock.json | config-or-data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_0_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_0_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_0_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_1_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_1_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_1_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_10_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_10_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_10_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_11_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_11_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_11_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_12_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_12_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_12_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_13_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_13_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_13_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_14_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_15_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_15_EXPORTS_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_15_EXPORTS_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_15_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_15_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_2_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_2_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_2_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_3_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_3_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_3_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_4_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_4_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_4_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_5_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_5_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_5_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_6_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_6_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_6_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_7_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_7_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_7_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_8_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_8_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_8_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_9_AUDIT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_9_FIXES.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_9_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PHASE_B_AUDIT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_01_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_02_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_03_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_04_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_05_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_06_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_07_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_08_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_09_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_10_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_11_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_12_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_13_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_14_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_15_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_16_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_17_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_18_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_19_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_20_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_21_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_22_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_BATCH_REPORTS/PHASE_B_BATCH_23_REPORT.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_FIXES.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| PHASE_B_TEST_EVIDENCE.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| phpunit.xml | config-or-data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| pint.json | config-or-data | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| playwright.config.ts | frontend-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| PRODUCTION_DEPLOYMENT_READINESS.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| PRODUCTION_READINESS_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| public/.htaccess | web-config | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/favicon.ico | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/eventhub-logo.jpg | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/eventhub-logo.png | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-logo.jpg | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-logo.png | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-logo.svg | vector-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-mark.png | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-mark.svg | vector-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-mark-192.png | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/images/riwaj-grand-mark-512.png | binary-image | NOT_REVIEWED |  | unknown |  | Review required |  |
| public/index.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| public/manifest.webmanifest | pwa-manifest | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| public/sw.js | frontend-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| qa_tmp_bootstrap.php | php-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| qa_tmp_ids.php | php-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| qa_tmp_login_probe.mjs | frontend-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| qa_tmp_walk.mjs | frontend-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| README.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/css/app.css | frontend-style | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/js/app.js | frontend-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/js/bootstrap.js | frontend-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/components/app-flow-stepper.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/components/layouts/app.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/components/layouts/auth.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/components/layouts/public.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/components/luxury-alert-dialog.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/components/riwaj-header-logo.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/agreement.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/bookings-export.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/chef-kot.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/invoice.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/payments-export.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/quotation.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/salary-slip.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/documents/thermal-receipt.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/emails/notification.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/emails/password-reset.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/emails/verify-email.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/errors/404.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/errors/429.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/errors/500.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/layouts/app.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/admin-category-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/admin-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/attendance-calendar.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/customer-login.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/customer-register.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/forgot-password.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/login.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/register.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/reset-password.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/two-factor.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/auth/verify-email.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/calendar-shift-grid.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/customer-dashboard.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/customer-event-workspace.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/dashboard-operations.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/direct-booking.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/expense-tracker.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/floor-plan-designer.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/hall-chat.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/hall-media-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/hall-reviews.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/inventory-tracker.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/kitchen-kot-board.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/notification-center.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/package-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-about.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-availability-checker.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-chat-widget.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-contact.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-faqs.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-gallery.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-guest-rsvp.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-hall-details.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-marketplace.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-menus.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-policies.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-services.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-vendor-profile.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-vendors.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/public-venues.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/staff-attendance.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/staff-manager.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/staff-payroll.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/support-center.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/utility-fuel-tracker.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-beauty-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-bookings-board.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-caterer-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-decorator-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-finance-board.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-locations-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-payout-review.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-photographer-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-planner-dashboard.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/vendor-portfolio-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-quote-request.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-quotes-board.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/vendor-services-manager.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/venue-chat-widget.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/walk-in-booking-modal.blade.php | php-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| resources/views/livewire/whats-app-rsvp-manager.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/livewire/white-label-site.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| resources/views/welcome.blade.php | php-source | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| RIWAJ_GRAND_COMPLETE_AUDIT_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| RIWAJ_GRAND_REMAINING_GAPS.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| RIWAJ_GRAND_TEST_EVIDENCE.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| routes/api.php | route | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| routes/console.php | route | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| routes/web.php | route | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| SECURITY_AND_TENANT_ISOLATION_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| storage/app/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/app/private/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/app/public/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/cache/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/cache/data/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/sessions/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/testing/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/framework/views/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| storage/logs/.gitignore | runtime-cache | NOT_REVIEWED |  | unknown |  | Review required |  |
| TESTING_AND_BROWSER_QA_REPORT.md | documentation | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/browser/responsive-proof.spec.ts | frontend-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| tests/browser/website.spec.ts | frontend-source | NOT_REVIEWED |  | unknown |  | Review required |  |
| tests/Feature/AdminCategoryManagerTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AnalyticsIntegrityPhase11Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/ApiBookingFinancialIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ApiServiceBookingPermissionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AttendanceAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AttendanceCalendarTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AttendanceCoreRulesTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AttendanceIntegrityFixesTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AuthBoundaryHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/AuthenticationHardeningPhase1Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/AuthenticationSecurityRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/BookingBoundaryHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/BookingConcurrencyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/BookingHoldExpiryTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/BookingIntegrityPhase4Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/CalendarIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CalendarShiftAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CalendarViewsAndHoldExpiryTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CashOnlyPaymentTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ChatTenantIsolationSecurityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CompletionGapRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ComplimentaryOnboardingPolicyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ComprehensiveDashboardCrudAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ConciergeChatbotTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CoordinatorHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CrossTenantIsolationRegressionTest.php | test | REVIEWED | REVIEWED | unknown |  | No fix recorded | PHASE_B_AUDIT.md |
| tests/Feature/CustomerEventWorkspaceTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CustomerProfileTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CustomerQuotesPortalTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/CustomerSaasHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DashboardAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DashboardClickAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DashboardsRoleAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DatabaseIntegrityPhase3Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/DirectServiceBookingTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DocumentAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/DocumentLegalAccuracyPhase7Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/EmailVerificationSignedLinkTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/EndToEndSystemAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/EnterpriseExpansionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/EnterpriseRemediationAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ErpIntegrityHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ErpStaffPayrollAndInventoryTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ExampleTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ExpenseAndUtilityBoundaryTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ExpenseAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ExpenseVoidIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/FileUploadSecurityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/FinanceIntegrityPhase5Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/FinancialReportingIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/FreeLaunchAndInstantLiveApprovalTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/GenericVendorRegistrationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/HallListingContractTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/HallMediaManagerAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/HallMediaManagerPermissionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/HallOwnerAuthAndMediaTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/InteractiveActionSmokeTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/InventorySettlementPermissionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/MarketplaceCategoryBrowseTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/MultiTenantRbacPhase2Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/NotificationConsentPhase8Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/NotificationDeliveryTest.php | test | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| tests/Feature/OperationsIntegrityPhase6Test.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/PackageManagerPermissionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PasswordResetFlowTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PaymentIdempotencyConflictTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PayrollAttendanceIntegrationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PayrollPaymentIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PayrollSalarySourceTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PlatformHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PlatformRouteCrawlTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PortalRoleRoutingTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PortalRoutesTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PremiumAuditComplianceTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ProductionReadinessEndpointTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PublicBookingHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PublicChatbotTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PublicChatRateLimitTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PublicJsonLdSecurityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/PublicMarketplaceSeoTest.php | test | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| tests/Feature/ReloadProtectionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ReportExportTest.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Feature/ReviewsAndRatingsTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/RfqAwardConcurrencyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SaaSArchitectureAndAnalyticsTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SaaSSubscriptionAndErpTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SaaSTenantIsolationAndWorkflowTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SecurityBoundaryHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SecurityHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ServicePaymentOverpaymentHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ServicePaymentSubmissionHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/ServiceSettlementIntegrityTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/StaffAttendanceUniqueConstraintRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/StaffManagerRoleAssignmentTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/StrictCashOnlyEnforcementTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SubscriptionBoundaryHardeningTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SubscriptionLifecycleAndAutomationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SuperAdminProvisionAndServicesCatalogTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/SupportTicketTenancyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/TenantPrivacyAndSecurityAuditTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/TwoFactorChallengeHttpTest.php | test | REVIEWED | PARTIAL | unknown |  | No fix recorded |  |
| tests/Feature/UtilityExpenseIntegrationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/VendorCategoryTaxonomyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/VendorErpBoardsTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/VendorPayoutProcessingTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/VendorQuoteRequestTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/VendorWorkflowHardeningRegressionTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/WalkInBookingAuthorizationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Feature/WebsiteCustomizerAndDynamicSectionsTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/TestCase.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/ExampleTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/HallChatLockedContextTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/HallMediaUrlValidationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/MediaTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/PermissionMatrixLeastPrivilegeTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/PublicPageLockedContextTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/StaffPayrollMoneyTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| tests/Unit/TenantBrandTest.php | test | REVIEWED | FULLY READ | unknown |  | No fix recorded |  |
| tests/Unit/WhatsAppConfigurationTest.php | test | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
| TRUE_FILE_BY_FILE_REVIEW_MATRIX.csv | data | NOT_REVIEWED |  | unknown |  | Review required |  |
| UPDATED_CONSOLIDATED_TODO.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| VERIFIED_BUGS_AND_SECURITY_FINDINGS.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| VERIFIED_MISSING_FEATURES.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| VERIFIED_PRODUCTION_BLOCKERS.md | documentation | NOT_REVIEWED |  | unknown |  | Review required |  |
| vite.config.js | frontend-source | NOT_REVIEWED | INVENTORY ONLY | unknown |  | Review required |  |
