<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTenantStaff;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorDocument;
use App\Models\Venue;
use App\Policies\BookingPolicy;
use App\Policies\VendorDocumentPolicy;
use App\Support\PermissionMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Phase 2 — Multi-tenant isolation & RBAC regression coverage.
 *
 * F2  enterprise role permission drift (VENDOR_OWNER / VENDOR_ACCOUNTANT …)
 * F8  booking-manager role helper inconsistency (Spatie vs role column)
 * Cross-tenant access via policies and tenant-less staff.
 */
class MultiTenantRbacPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function secondTenant(): Tenant
    {
        return Tenant::create([
            'name' => 'Second Venue (Isolation Test)',
            'slug' => 'second-venue-'.uniqid(),
            'email' => 'second-'.uniqid().'@example.test',
            'phone' => '+923001112222',
            'status' => 'ACTIVE',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);
    }

    private function userFor(Tenant $tenant, string $role): User
    {
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => $role,
            'status' => 'ACTIVE',
        ]);

        $user->assignRole($role);

        return $user->fresh();
    }

    private function foreignBooking(Tenant $tenant): Booking
    {
        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Foreign Venue '.uniqid(),
            'slug' => 'foreign-venue-'.uniqid(),
            'city' => 'Lahore',
        ]);

        $hall = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Foreign Hall '.uniqid(),
            'slug' => 'foreign-hall-'.uniqid(),
        ]);

        return Booking::create([
            'tenant_id' => $tenant->id,
            'hall_id' => $hall->id,
            'booking_reference' => 'BK-'.strtoupper(substr(uniqid(), -6)),
            'customer_name' => 'Foreign Customer',
            'customer_phone' => '+923001234567',
            'event_type' => 'Barat',
            'event_date' => now()->addDays(30)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 100,
            'grand_total' => 1000,
            'advance_paid' => 0,
            'balance_due' => 1000,
            'status' => 'CONFIRMED',
        ]);
    }

    /* -------------------------------------------------------------- F2 parity */

    public function test_enterprise_roles_match_their_canonical_permission_sets(): void
    {
        $pairs = [
            ['ROLE_TENANT_OWNER', 'ROLE_VENDOR_OWNER'],
            ['ROLE_MANAGER', 'ROLE_VENDOR_MANAGER'],
            ['ROLE_ACCOUNTANT', 'ROLE_VENDOR_ACCOUNTANT'],
            ['ROLE_CHEF', 'ROLE_CATERING_STAFF'],
        ];

        foreach ($pairs as [$canonical, $enterprise]) {
            $a = PermissionMatrix::permissionsForRole($canonical);
            $b = PermissionMatrix::permissionsForRole($enterprise);
            sort($a);
            sort($b);

            $this->assertSame(
                $a,
                $b,
                "Permission drift between {$canonical} and {$enterprise}: "
                .'only-canonical=['.implode(',', array_diff($a, $b)).'] '
                .'only-enterprise=['.implode(',', array_diff($b, $a)).']'
            );
        }
    }

    public function test_vendor_owner_can_refund_like_a_tenant_owner(): void
    {
        $owner = $this->userFor(Tenant::query()->firstOrFail(), 'ROLE_VENDOR_OWNER');

        $this->assertTrue(PermissionMatrix::userCan($owner, 'payments.refund'));
    }

    public function test_vendor_accountant_matches_accountant_capabilities(): void
    {
        $accountant = $this->userFor(Tenant::query()->firstOrFail(), 'ROLE_VENDOR_ACCOUNTANT');

        $this->assertTrue(PermissionMatrix::userCan($accountant, 'inventory.view'));
        $this->assertFalse(PermissionMatrix::userCan($accountant, 'staff.attendance'));
    }

    /* ------------------------------------------------------------------ F8 */

    public function test_booking_manager_helper_recognises_spatie_assignment(): void
    {
        $user = User::factory()->create([
            'tenant_id' => Tenant::query()->firstOrFail()->id,
            'role' => 'ROLE_STAFF_MEMBER',
            'status' => 'ACTIVE',
        ]);

        $this->assertFalse($user->fresh()->isBookingManager());

        $user->assignRole('ROLE_BOOKING_MANAGER');

        $this->assertTrue($user->fresh()->isBookingManager());
    }

    /* ------------------------------------------- cross-tenant policy checks */

    public function test_tenant_owner_cannot_view_another_tenants_booking(): void
    {
        $home = Tenant::query()->firstOrFail();
        $other = $this->secondTenant();

        $owner = $this->userFor($home, 'ROLE_TENANT_OWNER');
        $foreignBooking = $this->foreignBooking($other);

        $this->assertFalse((new BookingPolicy)->view($owner, $foreignBooking));
        $this->assertFalse((new BookingPolicy)->update($owner, $foreignBooking));
        $this->assertFalse((new BookingPolicy)->cancel($owner, $foreignBooking));
    }

    public function test_customer_cannot_view_another_customers_booking(): void
    {
        $customer = User::factory()->create([
            'tenant_id' => null,
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        $foreignBooking = $this->foreignBooking($this->secondTenant());

        $this->assertFalse((new BookingPolicy)->view($customer->fresh(), $foreignBooking));
        $this->assertFalse((new BookingPolicy)->cancel($customer->fresh(), $foreignBooking));
    }

    public function test_vendor_document_policy_blocks_cross_tenant_and_non_owners(): void
    {
        $home = Tenant::query()->firstOrFail();
        $other = $this->secondTenant();

        $owner = $this->userFor($home, 'ROLE_TENANT_OWNER');
        $manager = $this->userFor($home, 'ROLE_MANAGER');

        $ownDocument = VendorDocument::create([
            'tenant_id' => $home->id,
            'doc_type' => 'LICENSE',
            'file_path' => 'docs/own.pdf',
            'status' => 'APPROVED',
        ]);

        $foreignDocument = VendorDocument::create([
            'tenant_id' => $other->id,
            'doc_type' => 'LICENSE',
            'file_path' => 'docs/foreign.pdf',
            'status' => 'APPROVED',
        ]);

        $policy = new VendorDocumentPolicy;

        $this->assertTrue($policy->view($owner, $ownDocument));
        $this->assertFalse($policy->view($owner, $foreignDocument));
        $this->assertFalse($policy->view($manager, $ownDocument));
    }

    public function test_tenant_less_staff_is_blocked_from_vendor_modules(): void
    {
        $user = User::factory()->create([
            'tenant_id' => null,
            'role' => 'ROLE_MANAGER',
            'status' => 'ACTIVE',
        ]);

        $request = Request::create('/inventory', 'GET');
        $request->setUserResolver(fn () => $user);

        $this->expectException(HttpException::class);

        (new EnsureTenantStaff)->handle(
            $request,
            fn () => new Response('ok')
        );
    }
}
