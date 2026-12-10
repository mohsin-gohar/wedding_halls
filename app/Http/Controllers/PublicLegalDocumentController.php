<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Published legal templates. Content is written to match the platform's
 * actual commercial architecture; it is NOT legal advice and requires
 * owner + qualified legal review before production launch.
 */
class PublicLegalDocumentController extends Controller
{
    public function vendorAgreement(): View
    {
        return $this->render(
            'Vendor Agreement',
            'vendor-agreement',
            [
                [
                    'title' => 'Parties & Relationship',
                    'body' => 'This agreement applies between Riwaj Grand (the platform) and any vendor ("you") who registers a business for public listing, quotation, booking or event services. You retain ownership of your services; you grant the platform a non-exclusive right to display your approved profile, portfolio, pricing and availability information on the marketplace while your listing and subscription are active.',
                ],
                [
                    'title' => 'Vendor Responsibilities',
                    'body' => 'Provide accurate business, contact, pricing and service information; keep portfolio and availability updated; deliver accepted services professionally; respect customer instructions; obey applicable law; and protect customer data. Misrepresentation, fraud, off-platform payment terms that conflict with platform policy, or harmful conduct may result in suspension.',
                ],
                [
                    'title' => 'Verification',
                    'body' => 'A business appears as verified only after the platform\'s required verification checks have actually been completed and approved. Verification is never granted automatically.',
                ],
                [
                    'title' => 'Commission',
                    'body' => 'The platform\'s commission on successful bookings follows the separately published Commission Policy and your configured agreement. Commission percentage is snapshotted when a booking is accepted. Commission becomes earned only when the booking reaches the configured successful state; cancelled, rejected, fraudulent or refunded portions are handled under the cancellation and refund rules. Vendor gross earnings are not platform income.',
                ],
                [
                    'title' => 'Payments — CASH ONLY',
                    'body' => 'Platform-recognised payments are recorded in cash (CASH) only. Customer payments remain pending until authorized staff verify physical cash was received; platform commission cash receipts remain pending until authorized platform finance staff verify them. No online payment gateway or non-cash method is accepted.',
                ],
                [
                    'title' => 'Subscription',
                    'body' => 'Optional paid plans (when enabled by the platform with BILLING_ENABLED) follow the Subscription Terms. Expiry or cancellation does not delete your vendor data; paid features are restricted according to your plan status while historical records remain.',
                ],
                [
                    'title' => 'Termination',
                    'body' => 'Either party may end the relationship subject to applicable law and unpaid amounts. Historical bookings, financial audit records and receipts are retained; vendors with historical records are not hard-deleted.',
                ],
                [
                    'title' => 'Owner & Legal Review',
                    'body' => 'This template is provided to match implemented platform behaviour. It is not legal advice; the owner must obtain qualified legal review and adapt it (including any tax, consumer-protection or sector requirements) before launch.',
                ],
            ]
        );
    }

    public function commissionPolicy(): View
    {
        return $this->render(
            'Commission Policy',
            'commission-policy',
            [
                [
                    'title' => 'Scope',
                    'body' => 'Riwaj Grand may earn a platform commission on successful bookings across wedding-hall, photography, catering, decoration, beauty, planning, transport, entertainment, invitations, clothing, equipment, cakes, hospitality and event services, plus separate SaaS subscription revenue. Commission rates are not hardcoded; they are platform-configured.',
                ],
                [
                    'title' => 'Rate Resolution',
                    'body' => 'For each booking the applicable rate is resolved, in order: (1) an individually configured tenant/business rate when explicitly overridden; (2) booking-type overrides; (3) vendor-category overrides; (4) the vendor\'s subscription-plan rate; (5) any existing individually configured legacy rate; (6) the global default. Sample seeded rates are editable starting points, not permanent rates.',
                ],
                [
                    'title' => 'Rate Snapshot',
                    'body' => 'The commission percentage applicable to a booking is snapshotted when the booking is accepted. Changing a future commission rate does not retroactively alter earlier bookings or historical financial records.',
                ],
                [
                    'title' => 'When Commission Is Earned',
                    'body' => 'Commission becomes earned when the booking reaches the configured successful conditions (fully paid / successfully completed per platform policy), not when a quotation is requested or listed. Rejected, cancelled, fraudulent or disputed bookings create no earned commission.',
                ],
                [
                    'title' => 'Cancellation, Refunds & Partial Payment',
                    'body' => 'Cancelled or rejected bookings carry no commission. Refunds reverse the relevant commission on refunded portions where reversal is applicable; partial payments do not trigger full commission; partial refunds reverse proportionally where supported. Any commission already recorded remains in immutable audit history with reversal entries, never silently rewritten.',
                ],
                [
                    'title' => 'Commission Earned vs Collected',
                    'body' => '"Commission earned" is accrued platform commission on successful bookings. "Commission collected" means verified physical cash actually received by authorized platform finance staff. Pending claims, invoices, wallet withholding and unpaid receivables are not collected income. Commission receivable tracks earned-less-collected indicatively.',
                ],
                [
                    'title' => 'Vendor Statements',
                    'body' => 'Vendors see gross amount, platform commission, net amount, outstanding, paid, payouts, earned commission withheld and commission statements. Payouts pay vendor NET amounts; platform commission is never paid out as vendor income.',
                ],
                [
                    'title' => 'CASH-ONLY Collection',
                    'body' => 'Commission collection records use CASH only. Authorized platform finance staff record claimed receipts; verified receipts count as collected. No non-cash method exists.',
                ],
                [
                    'title' => 'Owner Review',
                    'body' => 'Sample rates are seeded for owner review. Actual commercial agreements, tax treatment and refund handling require owner + legal review before launch.',
                ],
            ]
        );
    }

    public function subscriptionTerms(): View
    {
        return $this->render(
            'Subscription Terms',
            'subscription-terms',
            [
                [
                    'title' => 'Optional Paid Plans',
                    'body' => 'Paid vendor subscription plans apply only when the platform enables SaaS billing (BILLING_ENABLED=true). When billing is disabled, no subscription payment is required. Plan names, prices (weekly / monthly / yearly, PKR), trial duration, commission, limits and modules are platform-configured; seeded values are editable samples.',
                ],
                [
                    'title' => 'Canonical Tiers',
                    'body' => 'Canonical tiers offered are Free Listing, Starter, Growth, Professional and Enterprise. Existing legacy plans may remain for backward compatibility. Enterprise pricing may be set individually by the platform. Free Listing is not a paid renewal.',
                ],
                [
                    'title' => 'What Plans Cover',
                    'body' => 'Plans may vary: marketplace visibility, listing/portfolio limits, branches/locations, employees, monthly bookings, halls, category ERP modules, WhatsApp features, advanced reporting, custom website, support level, commission rate and add-ons. Server-side enforcement applies where implemented; consult current plan details.',
                ],
                [
                    'title' => 'Billing & Payment — CASH ONLY',
                    'body' => 'Subscription payments are recorded in CASH only. Amounts must match the selected plan price for the chosen billing cycle. A customer/vendor submission remains PENDING; only a Super Admin / authorized platform finance staff member verifies that physical cash was received and activates, renews or suspends. No online checkout or non-cash method.',
                ],
                [
                    'title' => 'Billing Cycles & Renewal',
                    'body' => 'Supported cycles: weekly, monthly, yearly. Renewal price and conditions are shown before submission. Renewals extend access from the current expiry when still active. Failed, pending, cancelled or rejected payments do not create active access.',
                ],
                [
                    'title' => 'Trial',
                    'body' => 'Trial duration, when offered, is shown before registration completes. Trial expiry converts to paid status only after verified renewal payment; no hidden auto-charge occurs.',
                ],
                [
                    'title' => 'Expiry, Grace & Suspension',
                    'body' => 'On expiry, a short grace period applies where configured; after it, paid features lock. Subscription status includes trial, active, grace, expired, past due, suspended, cancelled and renewal/payment pending where supported. Historical and vendor data are not deleted on expiry.',
                ],
                [
                    'title' => 'Cancellation & Upgrades / Downgrades',
                    'body' => 'Vendors may request cancellation or renewal; upgrades and downgrades change entitlements from the platform\'s applied effective date. No refund is promised; cancellation/refund handling follows the Cancellation & Refund Policy and platform terms.',
                ],
                [
                    'title' => 'Owner Review',
                    'body' => 'This template is provided to match implemented platform behaviour; owner + legal review is required before launch, including any tax, consumer-protection or refund obligations.',
                ],
            ]
        );
    }

    public function customerBookingTerms(): View
    {
        return $this->render(
            'Customer Booking Terms',
            'customer-booking-terms',
            [
                [
                    'title' => 'Scope',
                    'body' => 'These terms apply to customers who request quotations, accept quotations, make reservations or book venue shifts or vendor services through Riwaj Grand.',
                ],
                [
                    'title' => 'Accurate Information',
                    'body' => 'Provide accurate contact, event and requirement information. Inquiries are not confirmed bookings; confirmation requires the platform\'s stated reservation steps. Booking availability is shown live but confirmed once recorded under lock.',
                ],
                [
                    'title' => 'Prices & Quotations',
                    'body' => 'Prices are shown in PKR. Vendor quotations are binding only when accepted; the applicable price, scope and conditions are those on the accepted quotation / booking agreement. Platform commission affects vendor payout, not a disclosed extra customer fee unless explicitly shown.',
                ],
                [
                    'title' => 'Payments — CASH ONLY',
                    'body' => 'All new payments are CASH. Customer payment submissions remain pending until authorized staff verify physical cash. Token advance/installments/final settlement are separate cash records. No online card, bank transfer, cheque or other method is accepted.',
                ],
                [
                    'title' => 'Cancellation, Rescheduling & Refunds',
                    'body' => 'Cancellation, rescheduling and refunds follow the Cancellation & Refund Policy and the venue/vendor agreement. Customer refunds, where permitted, are cash refunds recorded by authorized staff. Platform-commission handling on cancellation follows the Commission Policy.',
                ],
                [
                    'title' => 'Vendor Responsibilities',
                    'body' => 'Vendors are responsible for delivering agreed services; venue operators are responsible for hall readiness, safety and local compliance for their booked shifts.',
                ],
                [
                    'title' => 'Customer Conduct',
                    'body' => 'You agree not to submit false payments, dispute verified records fraudulently, misuse private contact details shared for fulfilment, or use the platform unlawfully.',
                ],
                [
                    'title' => 'Privacy',
                    'body' => 'Personal data is processed per the Privacy Policy; contact details are shared with the vendor/venue to fulfil your booking.',
                ],
                [
                    'title' => 'Disputes',
                    'body' => 'Raise disputes through Support; platform review considers platform records; legal recourse remains subject to applicable law.',
                ],
                [
                    'title' => 'Owner Review',
                    'body' => 'This template is provided to match implemented platform behaviour; owner + legal review is required before launch.',
                ],
            ]
        );
    }

    /** @param array<int, array{title: string, body: string}> $sections */
    private function render(string $title, string $slug, array $sections): View
    {
        return view('policies.legal-document', [
            'title' => $title,
            'slug' => $slug,
            'sections' => $sections,
        ])->layout('components.layouts.public', ['title' => $title.' — Riwaj Grand Pakistan']);
    }
}
