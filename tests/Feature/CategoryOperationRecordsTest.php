<?php

namespace Tests\Feature;

use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\CategoryWorkflowService;
use App\Support\CategoryWorkflows;
use App\Support\PermissionMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CategoryOperationRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionMatrix::allPermissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }
    }

    public function test_category_workflows_define_record_types_for_named_gaps(): void
    {
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('transport'));
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('equipment-rentals'));
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('travel-hospitality'));
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('invitations-printing'));
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('clothing-fashion'));
        $this->assertNotEmpty(CategoryWorkflows::recordTypes('entertainment'));

        $this->assertContains('vehicle_dispatch', CategoryWorkflows::recordTypeKeys('transport'));
        $this->assertContains('damage_inspection', CategoryWorkflows::recordTypeKeys('equipment-rentals'));
        $this->assertContains('room_reservation', CategoryWorkflows::recordTypeKeys('travel-hospitality'));
        $this->assertContains('print_proof', CategoryWorkflows::recordTypeKeys('invitations-printing'));
        $this->assertContains('fitting', CategoryWorkflows::recordTypeKeys('clothing-fashion'));
        $this->assertContains('rehearsal', CategoryWorkflows::recordTypeKeys('entertainment'));
    }

    public function test_vendor_can_create_category_specific_operation_records_for_named_categories(): void
    {
        $cases = [
            ['transport', 'vehicle_dispatch', 'Vehicle #12 dispatch', ['vehicle' => 'Van-12', 'driver_name' => 'Ali', 'route' => 'Lahore-Gujranwala']],
            ['equipment-rentals', 'damage_inspection', 'Speaker inspection', ['item_name' => 'Speaker', 'damage_found' => 'yes', 'damage_note' => 'Scratched grill']],
            ['travel-hospitality', 'room_reservation', 'Room 204', ['room_number' => '204', 'guest_name' => 'Ahmed', 'check_in_at' => '2026-12-20 14:00']],
            ['invitations-printing', 'print_proof', 'Proof v2', ['proof_version' => 'v2', 'proof_status' => 'approved']],
            ['clothing-fashion', 'fitting', 'Bridal fitting', ['garment' => 'Lehenga', 'fit_status' => 'alteration_needed']],
            ['entertainment', 'rehearsal', 'Sound check', ['session_type' => 'sound_check', 'sound_check_status' => 'done']],
        ];

        foreach ($cases as [$slug, $type, $title, $meta]) {
            $category = VendorCategory::create(['name' => ucfirst($slug), 'slug' => $slug, 'booking_mode' => 'REQUEST_QUOTE']);
            $tenant = Tenant::create(['name' => $slug.' biz', 'slug' => $slug.'-biz-'.uniqid(), 'is_active' => true, 'business_type' => 'vendor', 'vendor_category_id' => $category->id]);
            $actor = $this->makeTenantUser($tenant, ['service-bookings.view', 'service-bookings.update']);
            $booking = ServiceBooking::create([
                'tenant_id' => $tenant->id,
                'customer_id' => $actor->id,
                'booking_reference' => ServiceBooking::generateReference(),
                'event_name' => 'Event',
                'event_type' => 'wedding',
                'event_date' => now()->addDays(10)->toDateString(),
                'venue' => 'Venue',
                'city' => 'Lahore',
                'guest_count' => 100,
                'quoted_amount' => 1000,
                'discount_amount' => 0,
                'commission_amount' => 0,
                'net_vendor_amount' => 1000,
                'advance_amount' => 0,
                'balance_due' => 1000,
                'status' => 'CONFIRMED',
            ]);

            $record = app(CategoryWorkflowService::class)->addRecord($booking, [
                'record_type' => $type,
                'title' => $title,
                'status' => 'open',
                'scheduled_at' => '2026-12-18 10:00:00',
                'assigned_user_id' => $actor->id,
                'meta' => $meta,
                'notes' => 'note',
            ], $actor);

            $this->assertInstanceOf(ServiceBookingOperationRecord::class, $record);
            $this->assertSame($tenant->id, $record->tenant_id);
            $this->assertSame($booking->id, $record->service_booking_id);
            $this->assertSame($type, $record->record_type);
            $this->assertSame($title, $record->title);
            $this->assertSame($slug, $record->category_slug);
            $this->assertSame('open', $record->status);
            $this->assertDatabaseHas('service_booking_operation_records', [
                'id' => $record->id,
                'tenant_id' => $tenant->id,
                'service_booking_id' => $booking->id,
                'record_type' => $type,
                'title' => $title,
            ]);
        }
    }

    public function test_operation_record_rejects_cross_tenant_assignment_and_unknown_type(): void
    {
        $category = VendorCategory::create(['name' => 'Transport', 'slug' => 'transport', 'booking_mode' => 'REQUEST_QUOTE']);
        $tenant = Tenant::create(['name' => 'T1', 'slug' => 't1-'.uniqid(), 'is_active' => true, 'business_type' => 'vendor', 'vendor_category_id' => $category->id]);
        $other = Tenant::create(['name' => 'T2', 'slug' => 't2-'.uniqid(), 'is_active' => true, 'business_type' => 'vendor', 'vendor_category_id' => $category->id]);
        $actor = $this->makeTenantUser($tenant, ['service-bookings.view', 'service-bookings.update']);
        $outsider = $this->makeTenantUser($other, ['service-bookings.view', 'service-bookings.update']);

        $booking = ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $actor->id,
            'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Event',
            'event_type' => 'wedding',
            'event_date' => now()->addDays(10)->toDateString(),
            'venue' => 'Venue',
            'city' => 'Lahore',
            'guest_count' => 100,
            'quoted_amount' => 1000,
            'discount_amount' => 0,
            'commission_amount' => 0,
            'net_vendor_amount' => 1000,
            'advance_amount' => 0,
            'balance_due' => 1000,
            'status' => 'CONFIRMED',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(CategoryWorkflowService::class)->addRecord($booking, [
            'record_type' => 'vehicle_dispatch',
            'title' => 'Dispatch',
            'assigned_user_id' => $outsider->id,
            'meta' => [],
        ], $actor);
    }

    public function test_operation_record_rejects_unknown_type(): void
    {
        $category = VendorCategory::create(['name' => 'Transport', 'slug' => 'transport', 'booking_mode' => 'REQUEST_QUOTE']);
        $tenant = Tenant::create(['name' => 'T1', 'slug' => 't1b-'.uniqid(), 'is_active' => true, 'business_type' => 'vendor', 'vendor_category_id' => $category->id]);
        $actor = $this->makeTenantUser($tenant, ['service-bookings.view', 'service-bookings.update']);

        $booking = ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $actor->id,
            'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Event',
            'event_type' => 'wedding',
            'event_date' => now()->addDays(10)->toDateString(),
            'venue' => 'Venue',
            'city' => 'Lahore',
            'guest_count' => 100,
            'quoted_amount' => 1000,
            'discount_amount' => 0,
            'commission_amount' => 0,
            'net_vendor_amount' => 1000,
            'advance_amount' => 0,
            'balance_due' => 1000,
            'status' => 'CONFIRMED',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(CategoryWorkflowService::class)->addRecord($booking, [
            'record_type' => 'not_a_real_type',
            'title' => 'Bad',
            'meta' => [],
        ], $actor);
    }

    private function makeTenantUser(Tenant $tenant, array $permissions): User
    {
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'ACTIVE',
        ]);

        $user->givePermissionTo($permissions);

        return $user;
    }
}
