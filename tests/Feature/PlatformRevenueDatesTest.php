<?php

namespace Tests\Feature;

use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\PlatformRevenueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Recognised cash revenue is attributed to the verification date
 * (approved_at), not the request creation date.
 */
class PlatformRevenueDatesTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): Tenant
    {
        return Tenant::create([
            'name' => 'Revenue Date Vendor '.uniqid(),
            'slug' => 'revenue-date-'.uniqid(),
            'email' => 'revenue-date-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
        ]);
    }

    private function plan(): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'name' => 'Revenue Date Plan '.uniqid(),
            'slug' => 'revenue-date-plan-'.uniqid(),
            'price_monthly' => 5000,
            'price_yearly' => 50000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
        ]);
    }

    private function payment(string $status, float $amount, \DateTimeInterface $createdAt, ?\DateTimeInterface $approvedAt): SubscriptionPayment
    {
        $payment = SubscriptionPayment::create([
            'tenant_id' => $this->tenant()->id,
            'subscription_plan_id' => $this->plan()->id,
            'billing_cycle' => 'MONTHLY',
            'amount' => $amount,
            'payment_method' => 'CASH',
            'status' => $status,
            'transaction_reference' => 'RD-'.uniqid(),
            'approved_at' => $approvedAt,
        ]);

        $payment->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();

        return $payment;
    }

    public function test_subscription_revenue_is_recognised_on_approval_month_not_creation_month(): void
    {
        $created = now()->subMonths(2)->startOfMonth()->addDays(2);
        $approved = now()->startOfMonth()->addDays(3);

        $this->payment('APPROVED', 5000.00, $created, $approved);
        // Pending cash is never revenue.
        $this->payment('PENDING', 9000.00, $created, null);

        $series = collect(app(PlatformRevenueService::class)->monthlySeries(4))->keyBy('month');

        $approvalBucket = $series[now()->format('Y-m')];
        $creationBucket = $series[$created->format('Y-m')];

        $this->assertSame(5000.0, (float) $approvalBucket['subscriptionCollected']);
        $this->assertSame(0.0, (float) $creationBucket['subscriptionCollected']);
        $this->assertSame(0.0, (float) $series[now()->format('Y-m')]['commissionEarned']);
    }

    public function test_legacy_approved_payment_without_approved_at_falls_back_to_created_at(): void
    {
        $created = now()->startOfMonth()->addDays(1);
        $this->payment('APPROVED', 3000.00, $created, null);

        $series = collect(app(PlatformRevenueService::class)->monthlySeries(2))->keyBy('month');

        $this->assertSame(3000.0, (float) $series[now()->format('Y-m')]['subscriptionCollected']);
    }
}
