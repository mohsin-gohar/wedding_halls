<?php

namespace Tests\Feature;

use App\Livewire\VendorFinanceBoard;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorWallet;
use App\Models\WalletTransaction;
use App\Services\ServiceBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VendorFinancePendingCashTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_cash_renders_booking_and_only_credits_the_ledger_after_verification(): void
    {
        $this->withoutVite();
        $tenant = Tenant::query()->create([
            'name' => 'Finance test vendor',
            'slug' => 'finance-pending-cash-test',
            'is_active' => true,
            'subscription_status' => 'ACTIVE',
        ]);
        $owner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        VendorWallet::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'wallet_provider' => 'CASH',
            'account_id' => 'QA-FINANCE-WALLET',
            'account_name' => 'Finance test wallet',
            'balance' => 0,
            'is_primary' => true,
        ]);
        $booking = ServiceBooking::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'booking_reference' => 'QA-FINANCE-BOOKING',
            'event_name' => 'Finance test event',
            'event_date' => now()->addMonth()->toDateString(),
            'quoted_amount' => 1500,
            'net_vendor_amount' => 1500,
            'status' => 'CONFIRMED',
            'payment_status' => 'UNPAID',
        ]);

        $payment = app(ServiceBookingService::class)->submitCustomerPayment($booking, [
            'amount' => 1500, 'kind' => 'FULL', 'method' => 'CASH', 'reference' => 'QA-FINANCE-RECEIPT',
        ], $customer->id)['payment'];
        $credits = WalletTransaction::query()->where('service_booking_id', $booking->id)->where('source', 'BOOKING_PAYMENT');
        $this->assertSame('PENDING', $payment->status);
        $this->assertSame('0.00', $booking->fresh()->paid_amount);
        $this->assertSame(0, $credits->count());

        Livewire::actingAs($owner)->test(VendorFinanceBoard::class)
            ->assertSee('QA-FINANCE-BOOKING')
            ->assertSee('Finance test event')
            ->assertSee('QA-FINANCE-RECEIPT')
            ->call('verifyPayment', $payment->id)
            ->assertSee('Cash payment verified.')
            ->assertDontSee('QA-FINANCE-RECEIPT');

        $this->assertSame('VERIFIED', $payment->fresh()->status);
        $this->assertSame('1500.00', $booking->fresh()->paid_amount);
        $this->assertSame(1, $credits->count());
    }
}
