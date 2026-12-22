<?php

namespace Tests\Feature;

use App\Livewire\CustomerDashboard;
use App\Models\ServiceBooking;
use App\Models\ServicePayment;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerWebCashReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function booking(User $customer, string $status = 'CONFIRMED'): ServiceBooking
    {
        $vendor = Tenant::create(['name' => 'Cash Report Test Vendor', 'slug' => 'cash-report-vendor']);

        return ServiceBooking::create([
            'tenant_id' => $vendor->id,
            'customer_id' => $customer->id,
            'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Synthetic catering',
            'event_date' => now()->addMonth()->toDateString(),
            'status' => $status,
            'quoted_amount' => 1000,
            'payment_status' => 'UNPAID',
        ]);
    }

    public function test_customer_reports_cash_without_credit_and_replaying_a_receipt_is_idempotent(): void
    {
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $booking = $this->booking($customer);
        $dashboard = Livewire::actingAs($customer)->test(CustomerDashboard::class)
            ->call('switchTab', 'quotes')
            ->assertSee('Report cash paid')
            ->call('openCashReport', $booking->id)
            ->assertSee('This does not transfer money or confirm payment.')
            ->set('cashReportAmount', '600.25')
            ->set('cashReportReference', 'rcpt-001')
            ->call('submitCashReport')
            ->assertHasErrors(['cashReportAttested' => 'accepted']);

        $this->assertDatabaseCount('service_payments', 0);

        $dashboard->set('cashReportAttested', true)
            ->call('submitCashReport')
            ->assertHasNoErrors()
            ->assertSee('PKR 600.25 awaiting verification')
            ->assertSee('Your balance has not changed');

        $this->assertDatabaseHas('service_payments', [
            'tenant_id' => $booking->tenant_id,
            'customer_id' => $customer->id,
            'service_booking_id' => $booking->id,
            'reference' => 'RCPT-001',
            'amount' => 600.25,
            'status' => 'PENDING',
            'method' => 'CASH',
        ]);
        $this->assertSame('0.00', $booking->fresh()->paid_amount);
        $this->assertSame('UNPAID', $booking->fresh()->payment_status);
        $this->assertSame(0, WalletTransaction::query()->where('service_booking_id', $booking->id)->count());

        $dashboard->call('openCashReport', $booking->id)
            ->set('cashReportAmount', '600.25')
            ->set('cashReportReference', 'RCPT-001')
            ->set('cashReportAttested', true)
            ->call('submitCashReport')
            ->assertSee('No duplicate was added.');

        $this->assertSame(1, ServicePayment::query()->where('service_booking_id', $booking->id)->count());
    }

    public function test_only_the_owner_of_a_confirmed_service_booking_can_report_cash(): void
    {
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $other = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $booking = $this->booking($customer, 'ACCEPTED');

        Livewire::actingAs($other)->test(CustomerDashboard::class)
            ->call('openCashReport', $booking->id)
            ->assertNotFound();

        $dashboard = Livewire::actingAs($customer)->test(CustomerDashboard::class)
            ->call('switchTab', 'quotes')
            ->assertDontSee('Report cash paid')
            ->call('openCashReport', $booking->id)
            ->assertSee('Cash can only be reported for a confirmed service booking.');

        $booking->update(['status' => 'CONFIRMED']);
        $dashboard->call('openCashReport', $booking->id)
            ->set('cashReportAmount', '600')
            ->set('cashReportReference', 'STALE-STATUS')
            ->set('cashReportAttested', true);

        $booking->update(['status' => 'CANCELLED']);
        $dashboard->call('submitCashReport')
            ->assertSee('Cash can only be reported for a confirmed service booking.');

        $this->assertDatabaseCount('service_payments', 0);
    }
}
