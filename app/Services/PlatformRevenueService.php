<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CommissionCollection;
use App\Models\Payment;
use App\Models\ServiceBooking;
use App\Models\ServicePayment;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\VendorCategory;
use App\Models\VendorPayout;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;

/**
 * Real, ledger-backed platform revenue reporting. Never presents GMV
 * (total booking value) as platform income.
 *
 * Concepts kept separate:
 *   GMV (gross booking value)        — marketplace volume, NOT platform revenue.
 *   Vendor gross earnings            — amount payable/given to vendors on bookings.
 *   Commission earned                — platform commission accrued on successful,
 *                                      fully paid bookings (less reversals).
 *   Commission collected             — actual verified cash received by platform.
 *   Subscription revenue collected   — verified/approved subscription cash.
 *   Payout liabilities               — amounts owed out to vendors.
 *   Refunds                          — customer refunds recorded.
 *   Net platform revenue             — commission collected + subscription
 *                                      collected (actual verified cash only).
 */
class PlatformRevenueService
{
    /** @return array<string, mixed> */
    public function summary(): array
    {
        $subscriptionCollected = round((float) SubscriptionPayment::query()
            ->where('status', 'APPROVED')->sum('amount'), 2);
        $subscriptionPending = round((float) SubscriptionPayment::query()
            ->where('status', 'PENDING')->sum('amount'), 2);
        $subscriptionPendingCount = SubscriptionPayment::query()
            ->where('status', 'PENDING')->count();

        $commissionDebits = round((float) WalletTransaction::query()
            ->where('type', 'DEBIT')->where('source', 'COMMISSION')->sum('amount'), 2);
        $walletCommissionCredits = round((float) WalletTransaction::query()
            ->where('type', 'CREDIT')->where('source', 'COMMISSION')->sum('amount'), 2);

        // Service-booking commission: wallet accrual minus wallet credits and
        // minus cumulative per-booking refund reversals (append-only field).
        $serviceCommissionReversed = round((float) ServiceBooking::query()->sum('commission_reversed_amount'), 2);
        $serviceCommissionEarned = max(0.0, round($commissionDebits - $walletCommissionCredits - $serviceCommissionReversed, 2));
        $commissionReversals = round($walletCommissionCredits + $serviceCommissionReversed, 2);

        // Hall-booking commission: snapshot accrued minus proportional
        // refund reversals; cancelled/declined bookings carry no commission.
        $hallCommissionEarned = Booking::query()
            ->whereNotNull('commission_accrued_at')
            ->get(['commission_amount', 'commission_reversed_amount', 'status'])
            ->sum(function ($booking): float {
                if (in_array($booking->status, ['CANCELLED', 'DECLINED', 'REJECTED'], true)) {
                    return 0.0;
                }

                return max(0.0, round((float) ($booking->commission_amount ?? 0) - (float) ($booking->commission_reversed_amount ?? 0), 2));
            });
        $hallCommissionEarned = round($hallCommissionEarned, 2);

        $commissionEarned = round($serviceCommissionEarned + $hallCommissionEarned, 2);

        $commissionService = app(CommissionCollectionService::class);
        $commissionCollected = $commissionService->verifiedTotal();
        $commissionPendingCollection = $commissionService->pendingTotal();
        $commissionReceivable = max(0.0, round($commissionEarned - $commissionCollected, 2));

        $payoutsOutstanding = round((float) VendorPayout::query()
            ->whereIn('status', ['REQUESTED', 'PROCESSING'])->sum('amount'), 2);
        $payoutsPaid = round((float) VendorPayout::query()
            ->where('status', 'PAID')->sum('amount'), 2);

        $hallRefunds = round((float) Payment::query()
            ->where('payment_type', 'REFUND')->sum('amount'), 2);
        $serviceRefunds = round((float) ServicePayment::query()
            ->where('kind', 'REFUND')->where('status', '!=', 'REJECTED')->sum('amount'), 2);
        $refunds = round($hallRefunds + $serviceRefunds, 2);

        // GMV: total booking value (NOT platform revenue).
        $hallGmv = round((float) Booking::query()
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])->sum('grand_total'), 2);
        $serviceGmv = round((float) ServiceBooking::query()
            ->whereNotIn('status', ['CANCELLED', 'DECLINED'])->sum('quoted_amount'), 2);
        $gmv = round($hallGmv + $serviceGmv, 2);

        // Vendor gross earnings on successful service bookings.
        $vendorGrossEarnings = round((float) ServiceBooking::query()
            ->where('payment_status', 'PAID')
            ->whereNotIn('status', ['CANCELLED', 'DECLINED'])->sum('quoted_amount'), 2);

        // Net platform revenue counts only actual verified cash: approved
        // subscription cash + verified commission cash. Accrual reversals
        // affect commissionEarned, never money that was actually collected.
        $netPlatformRevenue = round($subscriptionCollected + $commissionCollected, 2);

        return [
            // Subscription revenue
            'subscriptionCollected' => $subscriptionCollected,
            'subscriptionPending' => $subscriptionPending,
            'subscriptionPendingCount' => $subscriptionPendingCount,
            // Commission revenue
            'commissionEarned' => $commissionEarned,
            'commissionCollected' => $commissionCollected,
            'commissionReceivable' => $commissionReceivable,
            'commissionPendingCollection' => $commissionPendingCollection,
            'commissionReversals' => $commissionReversals,
            // Other platform figures
            'payoutsOutstanding' => $payoutsOutstanding,
            'payoutsPaid' => $payoutsPaid,
            'refunds' => $refunds,
            'hallRefunds' => $hallRefunds,
            'serviceRefunds' => $serviceRefunds,
            'gmv' => $gmv,
            'hallGmv' => $hallGmv,
            'serviceGmv' => $serviceGmv,
            'vendorGrossEarnings' => $vendorGrossEarnings,
            'netPlatformRevenue' => $netPlatformRevenue,
        ];
    }

    /**
     * Monthly series (oldest first) for platform-owned revenue streams.
     * Booking GMV is intentionally excluded.
     *
     * @return array<int, array<string, mixed>>
     */
    public function monthlySeries(int $months = 12): array
    {
        $months = max(1, min(36, $months));
        $start = Carbon::now()->startOfMonth()->subMonths($months - 1);
        $series = [];

        for ($i = 0; $i < $months; $i++) {
            $monthStart = $start->copy()->addMonths($i);
            $monthEnd = $monthStart->copy()->addMonth();

            // Cash revenue is recognised when physical cash was verified
            // (approved_at), not when the row was created. Historical rows
            // without approved_at fall back to created_at; no data is rewritten.
            $subscription = round((float) SubscriptionPayment::query()
                ->where('status', 'APPROVED')
                ->where(function ($query) use ($monthStart, $monthEnd): void {
                    $query->where(function ($verified) use ($monthStart, $monthEnd): void {
                        $verified->whereNotNull('approved_at')
                            ->where('approved_at', '>=', $monthStart)
                            ->where('approved_at', '<', $monthEnd);
                    })->orWhere(function ($legacy) use ($monthStart, $monthEnd): void {
                        $legacy->whereNull('approved_at')
                            ->where('created_at', '>=', $monthStart)
                            ->where('created_at', '<', $monthEnd);
                    });
                })
                ->sum('amount'), 2);

            // Commission accrued in month: service wallet debits − credits,
            // plus hall commission accrued that month (net of reversals;
            // reversal month attribution is approximate because the reversal
            // field is cumulative).
            $commission = round(
                (float) WalletTransaction::query()
                    ->where('type', 'DEBIT')->where('source', 'COMMISSION')
                    ->where('created_at', '>=', $monthStart)->where('created_at', '<', $monthEnd)->sum('amount')
                - (float) WalletTransaction::query()
                    ->where('type', 'CREDIT')->where('source', 'COMMISSION')
                    ->where('created_at', '>=', $monthStart)->where('created_at', '<', $monthEnd)->sum('amount'),
                2
            );

            $hallCommission = round((float) Booking::query()
                ->whereNotNull('commission_accrued_at')
                ->where('commission_accrued_at', '>=', $monthStart)
                ->where('commission_accrued_at', '<', $monthEnd)
                ->whereNotIn('status', ['CANCELLED', 'DECLINED', 'REJECTED'])
                ->selectRaw('COALESCE(SUM(commission_amount - commission_reversed_amount), 0) as net_commission')
                ->value('net_commission'), 2);

            $commission = round($commission + $hallCommission, 2);

            $collected = round((float) CommissionCollection::query()
                ->where('status', CommissionCollection::STATUS_VERIFIED)
                ->where('verified_at', '>=', $monthStart)->where('verified_at', '<', $monthEnd)
                ->sum('amount'), 2);

            $series[] = [
                'month' => $monthStart->format('Y-m'),
                'subscriptionCollected' => $subscription,
                'commissionEarned' => $commission,
                'commissionCollected' => $collected,
                'netPlatformRevenue' => round($subscription + $collected, 2),
            ];
        }

        return $series;
    }

    /** @return array<int, array<string, mixed>> */
    public function commissionByCategory(): array
    {
        $rows = ServiceBooking::query()
            ->where('payment_status', 'PAID')
            ->whereNotIn('status', ['CANCELLED', 'DECLINED'])
            ->selectRaw('vendor_category_id, SUM(commission_amount - commission_reversed_amount) as commission_amount, SUM(quoted_amount) as booking_value, COUNT(*) as bookings')
            ->groupBy('vendor_category_id')
            ->get();

        $names = VendorCategory::query()->pluck('name', 'id');

        $byCategory = [];
        foreach ($rows as $row) {
            $name = $names[$row->vendor_category_id] ?? 'Uncategorised';
            $byCategory[$name] ??= ['commissionEarned' => 0.0, 'bookingValue' => 0.0, 'bookings' => 0];
            $byCategory[$name]['commissionEarned'] += (float) $row->commission_amount;
            $byCategory[$name]['bookingValue'] += (float) $row->booking_value;
            $byCategory[$name]['bookings'] += (int) $row->bookings;
        }

        // Hall-booking commission attributed to the hall vendor's category.
        $hallRows = Booking::query()
            ->whereNotNull('commission_accrued_at')
            ->whereNotIn('status', ['CANCELLED', 'DECLINED', 'REJECTED'])
            ->get(['tenant_id', 'grand_total', 'commission_amount', 'commission_reversed_amount'])
            ->groupBy('tenant_id');

        $tenantNames = Tenant::query()
            ->with('vendorCategory')
            ->whereIn('id', $hallRows->keys())
            ->get()
            ->mapWithKeys(fn (Tenant $tenant) => [(string) $tenant->id => $tenant->vendorCategory?->name ?? 'Uncategorised']);

        foreach ($hallRows as $tenantId => $bookings) {
            $name = $tenantNames[(string) $tenantId] ?? 'Uncategorised';
            $hallCommission = $bookings->sum(
                fn ($booking): float => max(0.0, (float) $booking->commission_amount - (float) $booking->commission_reversed_amount)
            );

            $byCategory[$name] ??= ['commissionEarned' => 0.0, 'bookingValue' => 0.0, 'bookings' => 0];
            $byCategory[$name]['commissionEarned'] += $hallCommission;
            $byCategory[$name]['bookingValue'] += (float) $bookings->sum('grand_total');
            $byCategory[$name]['bookings'] += $bookings->count();
        }

        return collect($byCategory)
            ->map(fn (array $data, string $category) => [
                'category' => $category,
                'commissionEarned' => round($data['commissionEarned'], 2),
                'bookingValue' => round($data['bookingValue'], 2),
                'bookings' => $data['bookings'],
            ])
            ->sortByDesc('commissionEarned')
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function subscriptionByPlan(): array
    {
        $rows = SubscriptionPayment::query()
            ->where('status', 'APPROVED')
            ->selectRaw('subscription_plan_id, SUM(amount) as amount, COUNT(*) as payments')
            ->groupBy('subscription_plan_id')
            ->get();

        $names = SubscriptionPlan::query()->pluck('name', 'id');

        return $rows->map(fn ($row) => [
            'plan' => $names[$row->subscription_plan_id] ?? 'Unknown plan',
            'collected' => round((float) $row->amount, 2),
            'payments' => (int) $row->payments,
        ])->sortByDesc('collected')->values()->all();
    }
}
