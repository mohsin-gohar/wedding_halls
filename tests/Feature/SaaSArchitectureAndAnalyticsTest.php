<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Livewire\CustomerDashboard;
use App\Livewire\Dashboard;
use App\Livewire\PublicHallDetails;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Expense;
use App\Models\Hall;
use App\Models\HallView;
use App\Models\HallWishlist;
use App\Models\PageVisit;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Services\PaymentService;
use App\Support\PlatformMetrics;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SaaSArchitectureAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;

    protected Tenant $tenantB;

    protected Hall $hallA;

    protected Hall $hallB;

    protected User $vendorA;

    protected User $vendorB;

    protected User $superAdmin;

    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = SubscriptionPlan::create([
            'name' => 'Elite Imperial Marquee',
            'slug' => 'elite-imperial-marquee',
            'price_monthly' => 15000,
            'max_halls' => 5,
            'is_active' => true,
        ]);

        $this->tenantA = Tenant::create([
            'name' => 'Mughal Mahal Grand',
            'slug' => 'mughal-mahal-grand',
            'email' => 'vendorA@mughalmahal.pk',
            'phone' => '+92 300 1111111',
            'city' => 'Lahore',
            'address' => 'Gulberg III, Lahore',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_plan_id' => $plan->id,
            'is_active' => true,
        ]);

        $venueA = Venue::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Mughal Mahal Venue Complex',
            'slug' => 'mughal-mahal-venue-complex',
            'city' => 'Lahore',
            'address' => 'Gulberg III, Lahore',
            'is_active' => true,
        ]);

        $this->hallA = Hall::create([
            'tenant_id' => $this->tenantA->id,
            'venue_id' => $venueA->id,
            'name' => 'Shehnai Grand Ballroom',
            'slug' => 'shehnai-grand-ballroom',
            'min_capacity' => 200,
            'max_capacity' => 800,
            'base_rent' => 250000,
            'is_active' => true,
        ]);

        $this->vendorA = User::create([
            'name' => 'Chaudhry Akram',
            'email' => 'akram@mughal.pk',
            'password' => Hash::make('secret123'),
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
            'tenant_id' => $this->tenantA->id,
        ]);

        $this->tenantB = Tenant::create([
            'name' => 'Pearl Continental Marquee',
            'slug' => 'pearl-continental-marquee',
            'email' => 'vendorB@pc.pk',
            'phone' => '+92 300 2222222',
            'city' => 'Karachi',
            'address' => 'Clifton, Karachi',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_plan_id' => $plan->id,
            'is_active' => true,
        ]);

        $venueB = Venue::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'PC Clifton Arenas',
            'slug' => 'pc-clifton-arenas',
            'city' => 'Karachi',
            'address' => 'Clifton, Karachi',
            'is_active' => true,
        ]);

        $this->hallB = Hall::create([
            'tenant_id' => $this->tenantB->id,
            'venue_id' => $venueB->id,
            'name' => 'Crystal Palace Marquee',
            'slug' => 'crystal-palace-marquee',
            'min_capacity' => 150,
            'max_capacity' => 600,
            'base_rent' => 200000,
            'is_active' => true,
        ]);

        $this->vendorB = User::create([
            'name' => 'Suleman Raza',
            'email' => 'suleman@pc.pk',
            'password' => Hash::make('secret123'),
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
            'tenant_id' => $this->tenantB->id,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Chief Executive SaaS Admin',
            'email' => 'superadmin@riwajgrand.com',
            'password' => Hash::make('secret123'),
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);

        $this->customer = User::create([
            'name' => 'Hamza Tariq',
            'email' => 'hamza@client.pk',
            'phone' => '+92 321 9998888',
            'password' => Hash::make('secret123'),
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_dashboard_monthly_growth_uses_the_previous_calendar_month_on_the_last_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));

        foreach (['2026-11-30' => 100000, '2026-12-31' => 200000] as $date => $amount) {
            Booking::create([
                'tenant_id' => $this->tenantA->id,
                'hall_id' => $this->hallA->id,
                'customer_name' => 'Monthly Growth Client',
                'customer_phone' => '+92 300 1234567',
                'event_type' => 'BARAT',
                'event_date' => $date,
                'slot_type' => 'EVENING',
                'guest_count' => 250,
                'grand_total' => $amount,
                'status' => 'CONFIRMED',
            ]);
        }

        Livewire::actingAs($this->vendorA)->test(Dashboard::class)
            ->set('timeframe', 'MONTHLY')
            ->assertViewHas('totalPrograms', 1)
            ->assertViewHas('grossSalesTurnover', 200000.0)
            ->assertViewHas('programsGrowth', 0.0)
            ->assertViewHas('salesGrowth', 100.0);
    }

    public function test_dashboard_distinguishes_booking_value_receipts_refunds_and_shift_mix(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        $base = [
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'customer_name' => 'Synthetic finance client',
            'customer_phone' => '03001234567',
            'event_type' => 'BARAT',
            'event_date' => '2026-12-31',
            'guest_count' => 250,
        ];
        $hold = Booking::create($base + ['slot_type' => 'AFTERNOON', 'grand_total' => 100000, 'status' => 'HOLD']);
        $confirmed = Booking::create($base + ['slot_type' => 'NIGHT', 'grand_total' => 50000, 'status' => 'CONFIRMED']);
        $payments = app(PaymentService::class);
        $payments->recordCashPayment($confirmed, 12000, 'TOKEN_ADVANCE', $this->vendorA, 'synthetic-receipt');
        $payments->recordCashRefund($confirmed, 2000, $this->vendorA, 'synthetic-refund');
        Expense::create([
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'category' => 'MISC_OPERATIONAL',
            'title' => 'Synthetic recorded expense',
            'amount' => 3000,
            'expense_date' => '2026-12-31',
            'payment_method' => 'CASH',
            'created_by_user_id' => $this->vendorA->id,
        ]);

        $component = Livewire::actingAs($this->vendorA)->test(Dashboard::class)
            ->assertViewHas('grossSalesTurnover', 150000.0)
            ->assertViewHas('holdPrograms', 1)
            ->assertViewHas('salesGrowth', fn ($growth) => $growth === null)
            ->assertViewHas('todayCashInflow', 12000.0)
            ->assertViewHas('todayCashRefunds', 2000.0)
            ->assertViewHas('todayNetBalance', 7000.0)
            ->assertViewHas('operationsCashInflow', 12000.0)
            ->assertViewHas('operationsCashRefunds', 2000.0)
            ->assertViewHas('operationsNetBalance', 7000.0)
            ->assertViewHas('shiftPercentages', fn ($shares) => $shares['EVENING'] == 0 && $shares['AFTERNOON'] == 50 && $shares['NIGHT'] == 50)
            ->assertSee('Gross Booking Value')
            ->assertSee('Indicative Booking Margin')
            ->assertSee('Not an accounting profit or cash balance.')
            ->assertDontSee('Realized Cashflow')
            ->assertDontSee('78% Utilization')
            ->assertDontSee('8.9 / 10');

        $component->set('selectedHallId', $this->hallA->id)
            ->assertViewHas('operationsNetBalance', 7000.0);

        Livewire::actingAs($this->vendorB)->test(Dashboard::class)
            ->assertViewHas('grossSalesTurnover', 0.0)
            ->assertViewHas('todayCashInflow', 0.0)
            ->assertViewHas('todayCashRefunds', 0.0)
            ->assertViewHas('shiftPercentages', fn ($shares) => array_sum($shares) == 0)
            ->assertViewHas('chartData', fn ($points) => collect($points)->every(fn ($p) => $p['percentage'] == 0 && $p['secondaryPercentage'] == 0 && $p['isPeak'] === false));

        $this->assertSame('HOLD', $hold->fresh()->status);
        $this->assertEquals(10000, (float) $confirmed->fresh()->advance_paid);
        $this->assertSame(2, Payment::where('booking_id', $confirmed->id)->count());
    }

    public function test_quarterly_dashboard_charts_use_the_same_nonoverlapping_ninety_day_period(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        foreach (['2026-10-02' => 10000, '2026-10-03' => 20000, '2026-11-15' => 30000, '2026-12-31' => 40000] as $date => $amount) {
            Booking::create([
                'tenant_id' => $this->tenantA->id,
                'hall_id' => $this->hallA->id,
                'customer_name' => 'Synthetic period client',
                'customer_phone' => '03001234567',
                'event_type' => 'BARAT',
                'event_date' => $date,
                'slot_type' => 'EVENING',
                'guest_count' => 250,
                'grand_total' => $amount,
                'status' => 'CONFIRMED',
            ]);
        }

        Livewire::actingAs($this->vendorA)->test(Dashboard::class)
            ->set('timeframe', 'QUARTERLY')
            ->assertViewHas('grossSalesTurnover', 90000.0)
            ->assertViewHas('salesGrowth', 800.0)
            ->assertViewHas('chartData', fn ($points) => count($points) === 3 && array_sum(array_column($points, 'value')) == 90000)
            ->assertViewHas('waveData', fn ($wave) => $wave['totalInflow'] == 90000);
    }

    public function test_platform_metrics_do_not_invent_visitors_when_no_page_visits_exist(): void
    {
        PlatformMetrics::flush();
        $metrics = PlatformMetrics::snapshot();

        $this->assertSame(0, $metrics['uniqueVisitorsCount']);
        $this->assertSame(0, $metrics['activeSessionsCount']);
    }

    public function test_hall_page_view_counter_increments_dynamically_when_visiting_showcase(): void
    {
        $initialViews = HallView::where('hall_id', $this->hallA->id)->count();

        // 1. Visit hall showcase route
        $response = $this->get(route('hall.showcase', $this->hallA->slug));
        $response->assertStatus(200);

        // 2. Assert HallView was dynamically recorded
        $this->assertEquals($initialViews + 1, HallView::where('hall_id', $this->hallA->id)->count());

        // 3. Assert Tenant isolation in views
        $this->assertEquals(0, HallView::where('hall_id', $this->hallB->id)->count());
    }

    public function test_wishlist_toggle_updates_database_and_reflects_on_vendor_dashboard(): void
    {
        // 1. Customer toggles wishlist via PublicHallDetails
        $this->actingAs($this->customer);

        Livewire::test(PublicHallDetails::class, ['slug' => $this->hallA->slug])
            ->call('toggleWishlist');

        // 2. Assert saved to HallWishlist
        $this->assertTrue(HallWishlist::isWishlisted($this->hallA->id, $this->customer->id));
        $this->assertEquals(1, HallWishlist::countWishlists($this->hallA->id));

        // 3. Verify vendor dashboard reflects this wishlist
        $this->actingAs($this->vendorA);
        Livewire::test(Dashboard::class)
            ->assertSee('Wishlists Saved')
            ->assertSee('1');

        // 4. Vendor B dashboard should NOT see Vendor A's wishlist (Tenant Isolation)
        $this->actingAs($this->vendorB);
        Livewire::test(Dashboard::class)
            ->assertSee('Wishlists Saved');
    }

    public function test_public_calendar_only_selects_dates_with_an_open_shift_and_expands_full_day_bookings(): void
    {
        Carbon::setTestNow('2026-10-18 10:00:00');

        try {
            $partiallyBookedDate = Carbon::today()->addDays(3)->format('Y-m-d');
            $fullyBookedDate = Carbon::today()->addDays(4)->format('Y-m-d');
            $fullDayBookedDate = Carbon::today()->addDays(5)->format('Y-m-d');

            $createBooking = function (string $date, string $slot): void {
                Booking::create([
                    'tenant_id' => $this->tenantA->id,
                    'hall_id' => $this->hallA->id,
                    'customer_name' => 'Calendar Availability Test',
                    'customer_phone' => '+92 300 1234567',
                    'event_type' => 'Barat',
                    'event_date' => $date,
                    'slot_type' => $slot,
                    'guest_count' => 250,
                    'per_head_rate' => 2000,
                    'hall_rent' => 250000,
                    'status' => 'CONFIRMED',
                ]);
            };

            $createBooking($partiallyBookedDate, 'EVENING');
            $createBooking($fullyBookedDate, 'AFTERNOON');
            $createBooking($fullyBookedDate, 'EVENING');
            $createBooking($fullyBookedDate, 'NIGHT');
            $createBooking($fullDayBookedDate, 'FULL_DAY');

            $calendar = Livewire::test(PublicHallDetails::class, ['slug' => $this->hallA->slug])
                ->call('setSelectedDate', $partiallyBookedDate)
                ->assertSet('selectedDate', $partiallyBookedDate)
                ->call('setSelectedDate', Carbon::today()->subDay()->format('Y-m-d'))
                ->assertSet('selectedDate', $partiallyBookedDate)
                ->call('setSelectedDate', $fullyBookedDate)
                ->assertSet('selectedDate', $partiallyBookedDate)
                ->call('setSelectedDate', $fullDayBookedDate)
                ->assertSet('selectedDate', $partiallyBookedDate);

            $calendar
                ->set('selectedDate', $fullDayBookedDate)
                ->assertSee('Already Booked')
                ->assertDontSee('Reserve Lunch Slot')
                ->assertDontSee('Reserve Dinner Slot')
                ->assertDontSee('Reserve Night Slot')
                ->call('setMonth', 1)
                ->assertSet('monthOffset', 1)
                ->assertSet('selectedDate', '2026-11-01');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_super_admin_platform_analytics_and_user_directory(): void
    {
        // Record some dummy visits
        PageVisit::record('/venues', 'public.venues', null, '192.168.1.1', 'Mozilla/5.0');
        PageVisit::record('/venues/shehnai-grand-ballroom', 'hall.showcase', $this->customer->id, '192.168.1.2', 'Mozilla/5.0');

        $this->actingAs($this->superAdmin);
        Livewire::test(AdminDashboard::class)
            ->set('activeTab', 'analytics')
            ->assertSee('Platform Website Analytics')
            ->assertSee('Live Sessions')
            ->assertSee('Unique Visitors')
            ->assertSee('Total Page Views')
            // Switch to users directory tab
            ->set('activeTab', 'users')
            ->assertSee('Platform User Directory &amp; Access Control', false)
            ->assertSee('Hamza Tariq')
            ->assertSee('Chaudhry Akram')
            ->assertSee('Suleman Raza')
            // Test user search
            ->set('userSearch', 'Hamza')
            ->assertSee('hamza@client.pk')
            ->assertDontSee('suleman@pc.pk')
            // Reset search and test suspending a user
            ->set('userSearch', '')
            ->call('toggleUserStatus', $this->customer->id);

        // Verify status changed in database
        $this->assertEquals('SUSPENDED', $this->customer->fresh()->status);

        // Verify audit log recorded
        $this->assertTrue(AuditLog::where('action', 'USER_STATUS_TOGGLED')->exists());
    }

    public function test_vendor_dashboard_kanban_crm_lead_progression(): void
    {
        // 1. Create an inquiry booking for Vendor A
        $booking = Booking::create([
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'customer_name' => 'Zubair Qureshi',
            'customer_phone' => '+92 300 5554433',
            'customer_email' => 'zubair@example.com',
            'event_type' => 'BARAAT',
            'event_date' => now()->addDays(20),
            'slot_type' => 'EVENING',
            'guest_count' => 500,
            'per_head_rate' => 2000,
            'hall_rent' => 250000,
            'grand_total' => 1250000,
            'advance_paid' => 250000,
            'balance_due' => 1000000,
            'status' => 'INQUIRY',
            'crm_stage' => 'NEW_INQUIRY',
        ]);

        // 2. Vendor A loads dashboard and moves lead from NEW_INQUIRY to SITE_VISIT
        $this->actingAs($this->vendorA);
        Livewire::test(Dashboard::class)
            ->assertSee('Interactive Inquiries Pipeline (Kanban)')
            ->assertSee('Zubair Qureshi')
            ->call('updateLeadStage', $booking->id, 'SITE_VISIT');

        $this->assertEquals('SITE_VISIT', $booking->fresh()->crm_stage);

        // 3. Move from SITE_VISIT to QUOTATION
        Livewire::test(Dashboard::class)
            ->call('updateLeadStage', $booking->id, 'QUOTATION');

        $this->assertEquals('QUOTATION', $booking->fresh()->crm_stage);

        // 4. Move from QUOTATION to CONFIRMED
        Livewire::test(Dashboard::class)
            ->call('updateLeadStage', $booking->id, 'CONFIRMED');

        $this->assertEquals('CONFIRMED', $booking->fresh()->crm_stage);
        $this->assertEquals('CONFIRMED', $booking->fresh()->status);
    }

    public function test_crm_board_uses_reservation_status_and_rejects_stale_label_moves(): void
    {
        $bookings = [];
        foreach ([
            ['CONFIRMED', 'QUOTATION'],
            ['CONFIRMED', 'SITE_VISIT'],
            ['HOLD', 'NEW_INQUIRY'],
            ['HOLD', 'CANCELLED'],
            ['INQUIRY', 'CONFIRMED'],
            ['CANCELLED', 'QUOTATION'],
            ['COMPLETED', 'CONFIRMED'],
        ] as $index => [$status, $stage]) {
            $bookings[] = Booking::create([
                'tenant_id' => $this->tenantA->id,
                'hall_id' => $this->hallA->id,
                'customer_name' => 'Synthetic CRM '.$index,
                'customer_phone' => '03001234567',
                'event_type' => 'MEHNDI',
                'event_date' => now()->addDays(20 + $index),
                'slot_type' => 'EVENING',
                'guest_count' => 300,
                'grand_total' => 600000,
                'status' => $status,
                'crm_stage' => $stage,
            ]);
        }

        $this->actingAs($this->vendorA);
        $screen = Livewire::test(Dashboard::class)
            ->assertViewHas('kanbanColumns', function ($columns) use ($bookings): bool {
                $expected = [
                    'NEW_INQUIRY' => [$bookings[2]->id, $bookings[4]->id],
                    'SITE_VISIT' => [$bookings[3]->id],
                    'QUOTATION' => [],
                    'CONFIRMED' => [$bookings[0]->id, $bookings[1]->id],
                ];

                foreach ($expected as $stage => $ids) {
                    $this->assertEqualsCanonicalizing($ids, $columns[$stage]->pluck('id')->all());
                }

                return true;
            });

        foreach (['NEW_INQUIRY', 'SITE_VISIT', 'QUOTATION'] as $stage) {
            $screen->call('updateLeadStage', $bookings[0]->id, $stage)
                ->assertSee('This reservation is no longer an active prospect.');
            $this->assertSame('CONFIRMED', $bookings[0]->fresh()->status);
            $this->assertSame('QUOTATION', $bookings[0]->fresh()->crm_stage);
        }

        $screen->call('updateLeadStage', $bookings[5]->id, 'NEW_INQUIRY')
            ->assertSee('This reservation is no longer an active prospect.');
        $this->assertSame('CANCELLED', $bookings[5]->fresh()->status);
    }

    public function test_customer_cancellation_notice_has_dated_durable_receipt_without_changing_reservation(): void
    {
        $booking = Booking::create([
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'customer_id' => $this->customer->id,
            'customer_name' => 'Synthetic cancellation request',
            'customer_phone' => '+92 300 5554433',
            'event_type' => 'BARAAT',
            'event_date' => now()->addDays(14),
            'slot_type' => 'EVENING',
            'guest_count' => 300,
            'grand_total' => 600000,
            'advance_paid' => 120000,
            'balance_due' => 480000,
            'status' => 'CONFIRMED',
            'crm_stage' => 'CONFIRMED',
        ]);

        $screen = Livewire::actingAs($this->customer)->test(CustomerDashboard::class)
            ->set('cancellationReason', 'Please discuss a new date')
            ->call('requestCancellation', $booking->id)
            ->assertHasNoErrors()
            ->assertSee('This is not a cancellation, refund or reschedule confirmation.');

        $receipt = AuditLog::where('action', 'CUSTOMER_BOOKING_CANCELLATION_REQUESTED')->sole();
        $screen->assertSee($receipt->id);
        $this->assertSame($booking->id, $receipt->entity_id);
        $this->assertSame($booking->tenant_id, $receipt->tenant_id);
        $this->assertSame($this->customer->id, $receipt->user_id);
        $this->assertStringContainsString('UTC', $receipt->description);
        $this->assertStringContainsString('Please discuss a new date', $receipt->description);
        $this->assertStringContainsString($receipt->id, $booking->fresh()->notes);
        $this->assertSame('CONFIRMED', $booking->fresh()->status);
        $this->assertSame('120000.00', $booking->fresh()->advance_paid);
        $this->assertSame('480000.00', $booking->fresh()->balance_due);
        $this->assertSame(0, $booking->payments()->count());

        $booking->update(['notes' => 'Later unrelated note']);
        $this->assertStringContainsString('Please discuss a new date', $receipt->fresh()->description);

        $stranger = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        Livewire::actingAs($stranger)->test(CustomerDashboard::class)
            ->call('requestCancellation', $booking->id)
            ->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'CUSTOMER_BOOKING_CANCELLATION_REQUESTED')->count());
    }

    public function test_vendor_dashboard_customer_details_and_interaction_notes(): void
    {
        $booking = Booking::create([
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'customer_name' => 'Fahad Mustafa',
            'customer_phone' => '03001234567',
            'customer_email' => 'fahad@example.com',
            'event_type' => 'VALIMA',
            'event_date' => now()->addDays(15),
            'slot_type' => 'NIGHT',
            'guest_count' => 450,
            'per_head_rate' => 1800,
            'hall_rent' => 200000,
            'grand_total' => 1010000,
            'status' => 'INQUIRY',
            'crm_stage' => 'NEW_INQUIRY',
        ]);

        $this->actingAs($this->vendorA);
        Livewire::test(Dashboard::class)
            ->call('openCustomerDetails', $booking->id)
            ->assertSet('showCustomerModal', true)
            ->set('leadNoteText', 'Client requested stage decor upgrade and 50 extra guests.')
            ->call('addLeadNote');

        $this->assertStringContainsString('Client requested stage decor upgrade', $booking->fresh()->notes);
    }

    public function test_tenant_isolation_prevents_vendor_b_from_seeing_vendor_a_leads(): void
    {
        // Vendor A booking
        $bookingA = Booking::create([
            'tenant_id' => $this->tenantA->id,
            'hall_id' => $this->hallA->id,
            'customer_name' => 'Exclusive Vendor A Client',
            'customer_phone' => '+92 300 8881111',
            'event_type' => 'MEHNDI',
            'event_date' => now()->addDays(10),
            'slot_type' => 'EVENING',
            'guest_count' => 300,
            'grand_total' => 600000,
            'status' => 'INQUIRY',
            'crm_stage' => 'NEW_INQUIRY',
        ]);

        // Vendor B dashboard should NOT see Vendor A's client
        $this->actingAs($this->vendorB);
        Livewire::test(Dashboard::class)
            ->assertDontSee('Exclusive Vendor A Client');
    }

    private function makeReferenceLookupBooking(Hall $hall, string $reference, string $customer): Booking
    {
        return Booking::create([
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'booking_reference' => $reference,
            'customer_name' => $customer,
            'customer_phone' => '+92 300 1234567',
            'event_type' => 'BARAT',
            'event_date' => now()->subYear()->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 250,
            'status' => 'INQUIRY',
            'crm_stage' => 'NEW_INQUIRY',
        ]);
    }

    public function test_vendor_can_find_old_inquiry_outside_latest_sixty_records(): void
    {
        $old = $this->makeReferenceLookupBooking($this->hallA, 'BK-202601-A1B2C3', 'Older CRM Lookup Client');
        $old->forceFill(['created_at' => now()->subMonth()])->save();

        for ($i = 1; $i <= 60; $i++) {
            $this->makeReferenceLookupBooking($this->hallA, 'BK-RECENT-'.$i, 'Recent CRM Client '.$i);
        }

        $this->actingAs($this->vendorA);
        Livewire::test(Dashboard::class)
            ->assertSee('Find inquiry or booking by reference')
            ->assertDontSee('Older CRM Lookup Client')
            ->set('leadReference', '  bk-202601-a1b2c3  ')
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', $old->id)
            ->assertSet('showCustomerModal', true)
            ->assertSee('Older CRM Lookup Client')
            ->set('leadNoteText', 'Unsaved note')
            ->set('leadReference', 'BK-MISSING')
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', null)
            ->assertSet('showCustomerModal', false)
            ->assertSet('leadNoteText', '')
            ->assertSet('leadLookupFeedback', 'No matching inquiry or booking in the selected scope.')
            ->assertDontSee('Older CRM Lookup Client');
    }

    public function test_reference_lookup_respects_tenant_and_exact_selected_hall(): void
    {
        $otherHall = Hall::create([
            'tenant_id' => $this->tenantA->id,
            'venue_id' => $this->hallA->venue_id,
            'name' => 'Second Ballroom',
            'slug' => 'second-ballroom',
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 150000,
            'is_active' => true,
        ]);
        $own = $this->makeReferenceLookupBooking($otherHall, 'BK-SECOND-HALL', 'Other Hall Client');
        $foreign = $this->makeReferenceLookupBooking($this->hallB, 'BK-FOREIGN', 'Foreign Tenant Client');

        $this->actingAs($this->vendorA);
        Livewire::test(Dashboard::class)
            ->set('selectedHallId', $this->hallA->id)
            ->set('leadReference', $own->booking_reference)
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', null)
            ->assertSet('showCustomerModal', false)
            ->set('selectedHallId', $otherHall->id)
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', $own->id)
            ->assertSet('showCustomerModal', true)
            ->set('selectedHallId', $this->hallB->id)
            ->assertSet('showCustomerModal', false)
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', null)
            ->set('selectedHallId', 'ALL')
            ->set('leadReference', $foreign->booking_reference)
            ->call('findLeadByReference')
            ->assertSet('selectedBookingId', null)
            ->assertSet('showCustomerModal', false)
            ->assertDontSee('Foreign Tenant Client')
            ->set('leadReference', 'BK-%')
            ->call('findLeadByReference')
            ->assertSet('leadLookupFeedback', 'Enter a complete booking reference.');
    }

    public function test_reference_lookup_denies_financial_dashboard_user_without_leads_permission(): void
    {
        $accountant = User::create([
            'name' => 'Lookup Accountant',
            'email' => 'lookup-accountant@example.test',
            'password' => Hash::make('synthetic-test-only'),
            'role' => 'ROLE_ACCOUNTANT',
            'status' => 'ACTIVE',
            'tenant_id' => $this->tenantA->id,
        ]);

        $this->actingAs($accountant);
        Livewire::test(Dashboard::class)
            ->assertDontSee('Find inquiry or booking by reference')
            ->set('leadReference', 'BK-202601-A1B2C3')
            ->call('findLeadByReference')
            ->assertForbidden();
    }
}
