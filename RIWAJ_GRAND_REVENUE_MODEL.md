# RIWAJ GRAND — REVENUE MODEL

**Status:** implemented + tested commercial infrastructure; **sample pricing & commission rates are seeded, editable starting points; NOT owner-approved production rates; NO revenue is guaranteed.**
**Date:** 2026-12-10 · **Currency:** PKR · **Policy:** **CASH ONLY** for every new financial record
**Branch:** `audit/riwaj-grand-completion` · **No commits / pushes / deploys**

---

## 1. What earns money (ads-free; legitimate revenue only)

1. **Vendor SaaS subscriptions** — optional paid plans (when `BILLING_ENABLED=true`): Free Listing / Starter / Growth / Professional / Enterprise (+ legacy plans); weekly / monthly / yearly; plan-level features + commission; add-ons; CASH `PENDING→APPROVED` Super Admin verification; **no online checkout**.
2. **Commission on successful bookings** — hall + marketplace service bookings; percentage snapshot at accepted; earned on fully paid / successful; cancelled/rejected/fraudulent excluded; refunds reverse proportional commission **where implemented** (see §8 verified partials); vendor categories + plans + per-booking + per-tenant + per-category configurable; **no advertisement revenue**.
3. **Optional paid add-ons** — schema + per-plan fields partial; `has_custom_domain`, `has_kitchen_kot`, `has_whatsapp_automation`, `has_accounting_reports`, `max_branches`, `max_portfolio_items`, `support_level`, separate add-ons **not all enforced**; pricing model `SubscriptionPayment` currently covers base subscription; **owner to configure**.

No AdSense / advertising networks / banner ads / intrusive ads. No fake revenue. Platform income is never inflated with GMV.

---

## 2. Concepts — separated (never conflate)

| Concept | Definition | Where verified | What it is NOT |
|---|---|---|---|
| **GMV** (gross merchandise/booking value) | Total value of confirmed/completed bookings + accepted service bookings (+ halls + services; cancelled excluded service; conditions per query) | `PlatformRevenueService::gmv`, `hallGmv`, `serviceGmv`, `PlatformMetrics::totalGmv`, `PlatformAnalyticsService` | **NOT platform revenue**; not commission; not vendor payout |
| **Vendor gross earnings** | Gross value earned by vendor on successful bookings before platform commission | `service_bookings.quoted_amount - discount` `PlatformRevenueService::vendorGrossEarnings`, `VendorFinanceBoard::gross`, `settleServiceBookingPayment::$gross`, hall booking value to hall operator | NOT platform income; NOT collected platform cash |
| **Platform commission earned** | Platform's share accrued on successful + fully paid bookings minus reversals, snapshot rate | `PlatformRevenueService::commissionEarned` = service wallet `COMMISSION DEBIT − CREDIT` + hall `commission_amount − commission_reversed_amount`, `service_bookings.commission_amount`, `bookings.commission_amount`, `VendorFinanceBoard::commission` | NOT yet collected; not GMV; not pending |
| **Platform commission collected** | Verified physical CASH received by platform re commission | `commission_collections` `VERIFIED`, `PlatformRevenueService::commissionCollected`, `commissionPendingCollection` pending, `CommissionCollectionService::verifiedTotal` | PENDING / REJECTED not counted; invoice not payment; vendor wallet not platform cash |
| **Subscription revenue collected** | Verified subscription CASH approved | `subscription_payments` `APPROVED`, `PlatformRevenueService::subscriptionCollected`, `subscriptionPending`, `PlatformAnalyticsService`, `subscriptionByPlan` | PENDING not counted; Free Listing no revenue; no online gateway |
| **Outstanding receivables** | Owed but not yet verified collected | `commissionReceivable` (max(0, earned − collected); indicative; findings on reversal) + `subscriptionPending`, `commissionPendingCollection`, hall `balance_due`, service `balanceDue`, `payments pending` + `Payment` pending + `commission_collections` `PENDING` | Pending claims are not collected revenue; `commissionReceivable` is indicative; `PENDING` not income |
| **Vendor payout liabilities** | What platform owes vendors | `vendor_payouts` `REQUESTED` + `PROCESSING` `payoutsOutstanding`, `PAID` `payoutsPaid`, `VendorFinanceBoard::pending_payout`, `wallet_balance`, `VendorWallet::balance`, payout reservations, `payouts_paid` | payouts paid are vendor payouts, not platform commission; wallet balance not verified platform cash |
| **Refunds** | Customer refunds + reversals | `payments` `REFUND`, `service_payments` `kind=REFUND`, `commission_reversed_amount`, `CREDIT COMMISSION` (if any), `ServicePayment REFUND`, hall `recordCashRefund`, service `reverseBookingPayment`, cancelled `VendorPayout` (finding on `service_booking_id` persistence); `PlatformRevenueService::refunds` | Refunds are not inflow; refunds reverse relevant commission when implemented; over-refund rejected |
| **Net platform revenue** | `subscriptionCollected + commissionCollected − commissionReversals` (see verified finding on reversal formula) | `PlatformRevenueService::netPlatformRevenue`. **Only verified cash in; no invoice/pending counted; no GMV added; vendor payouts not income; commission accrual not collected** | NOT profit; doesn't include operating expenses; `commissionReversals` currently `0` because nothing writes `CREDIT COMMISSION`; `commissionReversals` reduces `commissionEarned`, not `commissionCollected`; service-cancelled commission reversal + commission-collected correction are verified gaps |

---

## 3. Subscription revenue model

**Plans** (`subscription_plans`, PKR; `-1` = unlimited limits; additive seeder `firstOrCreate`; Super Admin edits when `BILLING_ENABLED`; no permanent hardcoded pricing in app logic; seeded samples):

**Canonical (sample, editable)**

| Tier | Weekly | Monthly | Yearly | Commission % | Branches | Portfolio | Halls | Staff | Bookings/mo | Trial | Custom web* | Kitchen* | WhatsApp* | Accounting* | Support |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Free Listing | 0 | 0 | 0 | 25 | 1 | 10 | 1 | 1 | 10 | 0 | No | No | No | No | community |
| Starter | 1,250 | 5,000 | 54,000 | 18 | 1 | 30 | 1 | 3 | 20 | 14 | No | Yes | No | Yes | community |
| Growth | 3,000 | 12,000 | 129,600 | 14 | 3 | 100 | 3 | 10 | 60 | 14 | Yes | Yes | Yes | Yes | email |
| Professional | 6,000 | 25,000 | 270,000 | 10 | 10 | 500 | 10 | 50 | 200 | 14 | Yes | Yes | Yes | Yes | priority |
| Enterprise | 25,000 | 100,000 | 1,080,000 | 8 | ∞ | ∞ | ∞ | ∞ | ∞ | 30 | Yes | Yes | Yes | Yes | dedicated |

\* `has_custom_domain`, `has_kitchen_kot`, `has_whatsapp_automation`, `has_accounting_reports` fields exist + editable; **not all server-side enforced**. **Legacy plans retained.** Sample pricing for owner review; production requires owner + legal + commercial approval. **Enterprise "custom pricing"** can be set per plan. **Free Listing** no paid renewal. 

**Billing cycles:** `WEEKLY`, `MONTHLY`, `YEARLY`. **Price integrity:** `renewSubscription` recomputes `$planAmount`, rejects tampered `$amount`, requires `$price_*>0`, CASH only, references, `PENDING`, `$autoApprove` Super Admin. **Collection:** `record/verify/reject` commission separate; subscription `approveSubscriptionPayment`, `rejectSubscriptionPayment`, `subscription_payments` + receipts + audit. **Activation:** `applyApprovedSubscription` / `approveSubscriptionPayment` extend from current expiry else now, set `ACTIVE`, `subscription_plan`, `subscription_plan_id`, `billing_cycle`, `subscription_starts_at`, `subscription_expires_at`, `is_active`. `WEEKLY→+7`, `MONTHLY→+1`, `YEARLY→+12`. **Renewal:** `renewSubscription`; no `RENEWAL_REQUESTED` yet; no cancellation portal; no expiry notifications; no proration. **BILLING_ENABLED=false** default Free Launch; **no silent auto-charge**; **pricing + fee terms shown** in `subscription-terms`; registration transparency incomplete; existing Free Launch terms need owner reconciliation. 

---

## 4. Commission model

**Rate (fraction `[0.0,0.95]`, percent inputs `12.5`/`0.125`, clamped, invalid rejected, NOT hardcoded):** `CommissionRateService`.
**Precedence:** per-tenant explicit `commission_rate_override` + `commission_rate` (percent) → per-booking-type `marketplace.commission.booking_type.{MODE}` → per-category `marketplace.commission.category.{slug}` → `subscription_plans.commission_rate` (percent; null inherit) → legacy per-tenant `commission_rate` → `marketplace.commission.default_rate` (fraction; default `0.05`; seeder `0.05`).
**Booking-type keys:** `SHIFT_VENUE`, `DATE_EVENT`, `HOURLY`, `APPOINTMENT`, `PER_HEAD`, `PROJECT`, `CONSULTATION`, `TRANSPORT`. **Category keys:** seeded slugs e.g. `wedding-halls`, `photography`, `catering`, `decoration`, `beauty-bridal`, `wedding-planners`, `transport`, `entertainment`, `invitations-printing`, `clothing-fashion`, `equipment-rentals`, `cakes-desserts`, `travel-hospitality`, `event-services`.
**Snapshot at accepted:** rate + `commission_amount`, `net_vendor_amount`, `commission_reversed_amount`, `commission_accrued_at` (hall); service `commission_amount`, `net_vendor_amount`; **later rate changes never rewrite historical bookings**; cancelled/rejected no commission; fraudulent excluded.
**Calculation (actual server-side, not client):**
```
subtotal        = max(0, quoted_or_grand_total − discount)      // hall uses grand_total incl. applicable tax per implementation
rate            = resolved_fraction                              // e.g. 12.5% → 0.125
commission      = round(subtotal * rate, 2)
vendor_net      = round(subtotal − commission, 2)
```
- **Service:** `calculateFinancials($quotedAmount, $discountAmount, $tenant)`. **Hall:** `commission_amount = grand_total * rate`. **Commission on tax:** currently commission applies to `grand_total` for hall; service `subtotal` excludes discount. **Owner review** on pre-tax commission basis. 
- **When earned:** booking reaches fully paid / configured successful; `settleServiceBookingPayment` only when `balanceDue() <= 0`; hall `accrueCommissionIfFullyPaid` only `advance_paid >= grand_total`. Not earned on quote request, pending, inquiry, partial, cancelled. 
- **When collected:** `commission_collections` `VERIFIED` CASH physical receipt verified by `commissions.manage`. Not invoice; not pending. 
- **Cancellation / refunds:** cancelled/rejected no earned; hall proportional `commission_reversed_amount += commission_amount * min(1, refund/grand_total)` on refund when accrued; reversal capped at `commission_amount`, never negative; service reversal partial (finding); commission already `VERIFIED` can't simply be rejected; correction workflow missing; findings honest. 
- **Vendor statement:** gross / commission / net / paid / outstanding / payouts / earned commission / payout requested; **vendor payout pays NET; platform keeps commission; commission itself not paid to vendor.** 

---

## 5. Invoice / collection / reconciliation workflow

**CASH ONLY. No online gateway. No BANK_TRANSFER / CHEQUE / ONLINE / CARD / wallet-checkout for new records. No fake automatic verification. No customer self-approval.**

### Customer → vendor booking
1. Customer requests quotation / reservation; inquiry/pending not confirmed; no payment assumed. 
2. Vendor quotation accepted OR direct booking created; server recomputes price + commission snapshot. 
3. Customer pays in **physical CASH** to vendor or venue per agreed arrangement; customer can `submitCustomerPayment` a PENDING claim; cannot verify. 
4. Authorized vendor staff `recordServicePayment` verified CASH OR verify customer-submitted CASH `verifyServicePayment`; hall `PaymentService::recordCashPayment` verified cash. 
5. Booking `paid_amount` updates; when fully paid `settleServiceBookingPayment` / `accrueCommissionIfFullyPaid`. 
6. Platform commission accrued + withheld / receivable; vendor `vendor_wallet` net payout requested; platform commission collection tracked separately in `commission_collections`. 
7. **Platform Finance + Super Admin verify platform commission CASH received** (`CommissionCollections`, `commissions.manage`, PENDING→VERIFIED; rejected doesn't count; reference replay idempotent). 
8. **Vendor payout** `requestVendorPayout`, `processVendorPayout` platform payout processing; `REQUESTED→PROCESSING→PAID`, rejected; reserved balance; audit; cash handover. 
9. **Refunds** authorized `recordCashRefund`, `reverseBookingPayment`, `ServicePayment kind=REFUND`, `payment_status=REFUNDED`, `commission_reversed_amount`, `VendorPayout REQUESTED→CANCELLED` (see finding re `service_booking_id`); customer refund separate; no negative. 
10. **Reconciliation** `PlatformRevenueService`; monthly; category; plan; vendor `VendorFinanceBoard`; `reconciliation.*` permission for finance; `ReportExport`; `FinanceIntegrity*`. **Generated invoice/quotation/receipt** documents `DocumentController`, printable; invoice ≠ payment. 

### Subscription
1. Vendor selects plan + cycle; transparency terms; Free Listing; `BILLING_ENABLED`. 
2. Vendor submits `renewSubscription` CASH `PENDING` with amount matching plan price + reference; blocked when `BILLING_ENABLED=false`. 
3. **Super Admin / authorized** verifies physical cash receipt `approveSubscriptionPayment`; payment `PENDING→APPROVED` + `rejectSubscriptionPayment`; activate + expiry; audit + notify. 
4. `subscription_payments` receipts + expiry + renewal; expired keeps data + locked paid features. 

### Financial integrity
- `DB::transaction` + `lockForUpdate`; `shared reservation locks`; idempotent references + replay matching + duplicate prevention; immutable `AuditLog`; append-only corrections; no history rewrites; `GuardsCashOnlyMethod`; server pricing; tenant isolation; no customer mutation; PKR; correct decimal. 

---

## 6. Worked examples (**ILLUSTRATIVE ONLY — sample numbers, not real revenue; rates are seeded sample + editable; not legal/tax advice**)

### Example A — single hall booking, Growth vendor (14% commission)
- Hall grand total `PKR 500,000`; rate `0.14`; `commission_amount = PKR 70,000`; `vendor_gross = PKR 500,000`; `vendor_net = PKR 430,000`. 
- Customer pays `PKR 500,000` cash (which pays vendor/platform per arrangement). 
- **GMV +500,000; vendor gross +500,000; platform commission earned +70,000**. 
- When commission `PKR 70,000` CASH received by platform + **VERIFIED**, `commission_collected +70,000`, `commission_receivable -70,000`, `net_platform_revenue +70,000`. 
- Vendor payout liability `+430,000` if platform holds funds; paid `-430,000` when processed. 
- Partial refund `PKR 100,000` (20%): commission reversal `-14,000` on `commission_amount`; `commission_earned -14,000`; customer refund `+100,000` recorded; payout/ledger per findings; **not actual commission collected reversal unless a verified negative correction is recorded**. 
- Cancelled + full refund: no retained commission; cancelled excluded; commission on refunded portion reversed **where implemented**; verified service-cancelled + paid gap. 

### Example B — Starter photography service, PER_HEAD/DATE_EVENT (18%)
- `quoted_amount PKR 80,000`, discount `PKR 0`; rate `0.18`; `commission PKR 14,400`; `vendor_net PKR 65,600`. 
- `commission_amount=14,400`, `net_vendor_amount=65,600`. Fully paid → `settle`. `PlatformRevenueService` `service` `commissionEarned +14,400`; `GMV +80,000`; `vendorGross +80,000`. 
- `commission_collections` `record PKR 14,400` `PENDING`; only `VERIFIED` → `commissionCollected +14,400`. 
- Monthly `commissionByCategory` for `photography` (or category slug) `+14,400`; `subscriptionByPlan` separate; `subscriptionCollected` not inflated. 

### Example C — Starter subscription monthly
- Plan Starter monthly `PKR 5,000`, weekly `PKR 1,250`, yearly `PKR 54,000`. 
- Vendor submits `MONTHLY PKR 5,000 CASH` `PENDING`; Super Admin verifies; `subscription_payments APPROVED`. 
- `subscriptionCollected +5,000`; `subscriptionPending` clears; `subscriptionByPlan Starter +5,000`; `netPlatformRevenue +5,000`. **Not added to GMV or vendor earnings.** 
- Pending claimed `PKR 5,000` shows `subscriptionPending`, **not** `subscriptionCollected`. 
- Expiry in 30 days; renewal `MONTHLY` `PKR 5,000`; no auto-charge; on cancellation no further renewal; no refund promised except owner/legal policy. 

### Example D — Free Listing
- `PKR 0` subscription. Booking commission rate `25%` sample; if booking successful `commission_earned = booking_value * 0.25`; **no subscription revenue**; plan/payout structure still applies; no invented revenue. 

### Example E — Cancelled + fully paid (verified nuance)
- Service commission accrued + cancelled + fully paid + full refund scenario **empirically tested in verification phase**: service commission remained in `commissionEarned`; no `CREDIT COMMISSION`. **Hall** cancelled + `commission_accrued_at` excludes cancelled + refund reversal if recorded reduces. **Finding; not hidden.** 

---

## 7. Revenue dashboard fields & reconciliation

**Super Admin Revenue Console** `route('admin.dashboard',['tab'=>'revenue'])`, `route('admin.commissions')`, rendered `admin-dashboard` `revenue`, `CommissionCollections`. 

**Cards** `netPlatformRevenue`, `subscriptionCollected`, `subscriptionPending`, `commissionEarned`, `commissionCollected`, `commissionReceivable`, `commissionPendingCollection`, `payoutsOutstanding`, `payoutsPaid`, `refunds`, `gmv`, `vendorGrossEarnings`, `commissionReversals`, plus `commissionReceivable`. 
**Monthly table** `monthlySeries`. **Category table** `commissionByCategory`. **Plan table** `subscriptionByPlan`. 
**Accuracy test** `test_revenue_service_separates_figures_and_never_counts_gmv_as_platform_income`, `test_gmv_counts_confirmed_and_completed_bookings_only`, `test_gmv_excludes_unconfirmed_hold_bookings`, `test_full_settlement...`, `HallBookingCommissionTest`, `ServiceSettlementIntegrityTest`. 

---

## 8. VERIFIED PARTIALS / FINDINGS (honest; source on hold in this verification phase; NOT claimed complete)

1. **Service commission reversal on cancelled + fully paid not complete.** No `CREDIT COMMISSION`; cancelled check filtering in my `serviceCommissionEarned` reads only wallet `COMMISSION`; `commissionEarned` doesn't reduce on cancelled + paid service unless a reversal exists; repo doesn't test cancelled + fully-paid service commission; empirical scenario reproduced. 
2. **`VendorPayout::$fillable` omits `service_booking_id`.** `requestVendorPayout` passes it; migration has column; not persisted; payout-cancellation matching can't work. 
3. **`commissionReversals` + `netPlatformRevenue` need correction** once reversal ledger exists; `commissionReversals` reduces `commissionEarned`, not `commissionCollected`. 
4. **Commission collection no `AuditLog`.** Timestamps + actor ids only. **Correction workflow** for already verified received commission; no negative correction; `VERIFIED` can't `reject`. 
5. **Monthly** hall + service split + incomplete `monthlySeries`; **category** service-only + hall GMV; **plan** subscription only; `commissionReceivable` indicative. 
6. **Concurrent** `commission_collections` reference insertion; **DB unique** not on `transaction_reference`; app replay. 
7. **Entitlements** §4 + `RIWAJ_GRAND_COMMERCIAL_COMPLETION_REPORT`. **Trial** + renewal + cancellation + notifications. 
8. **Owner-approved** rates + legal + tax + refund + cancellation + payout + `BILLING_ENABLED` + `BILLING` production template + Free Launch reconciliation. 
9. **No external** reconciliation against actual physical cash bank/bookkeeping; QuickBooks not implemented. 

---

## 9. Examples of what "money movement" means in CASH-ONLY architecture

- **Platform receiving customer payment:** verified CASH + record; pending claims not income; customer can't verify. 
- **Platform commission:** accrued vs `commission_collections VERIFIED`; `PENDING` not collected; receivables not revenue. 
- **Vendor payout:** vendor net; payout `REQUESTED/PROCESSING/PAID`; reserved; `PAID` payout ≠ platform income; wallet `balance_after`; no negative. 
- **Refunds:** customer refund recorded; reversal; not inflow. 
- **SaaS:** verified subscription `APPROVED`; pending; expired locks; no auto-charge. 
- **Expenses / payroll / vendor purchases:** CASH + void/append correction; payroll-linked expense corrections source workflow; not platform revenue; not in scope inflation. 

---

## 10. Owner launch configuration checklist (commercial)
- [ ] Set real per-tier + per-category + per-booking + per-tenant + global commission + refund + cancellation + payout reconciliation policy + verified collection process. 
- [ ] Review + approve sample pricing + renewal + trial + Free Listing + Enterprise + add-ons + `BILLING_ENABLED` + Free Launch. 
- [ ] Verify `commissions.manage`, `payouts.*`, `reconciliation.*`, `subscription.manage`, `payments.*` role assignments. 
- [ ] Fix verified findings §8 + regression tests (source changes now permitted). 
- [ ] Legal + tax + jurisdiction + contract + consumer + refund review. 
- [ ] Production env + hPanel + backups + monitoring + audit + retention + data processing. 
- [ ] Staging test: sample booking + commission + refund + cancelled + collection + payout + subscription + renewal + expired + cash refund + duplicate + tenant.

## 11. Repair addendum (2026-12-10, after independent audit)

The §8 findings were partially repaired and re-tested: service commission reversal on refund/cancellation is now recorded (proportional, capped, audited); `VendorPayout` is linked to its service booking so refunds can release the correct payout; `netPlatformRevenue` is now strictly `subscriptionCollected + commissionCollected` (verified CASH only) and no longer subtracts accrual reversals; commission collection rows now write audit events and can be corrected via a reasoned VERIFIED→REVERSED workflow with a tenant-scoped unique reference. Remaining: hall commission is accrued/reversed but not withheld from hall vendor payouts; commission already verified can only be reversed, not partially corrected; monthly/category attribution of reversals is approximate. See `OPENCODE_FINAL_AUDIT.md` and `OPENCODE_TEST_EVIDENCE.md` for the current evidence. Sample figures remain illustrative only; no revenue is guaranteed.
