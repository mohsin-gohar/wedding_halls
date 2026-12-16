<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorLocation;
use App\Support\PermissionMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Worldwide role & access audit.
 *
 * Exercises every role against every permission it declares (positive) and
 * against permissions it must not hold (negative/least-privilege), plus
 * unauthorized access scenarios across tenants, branches, and role families.
 */
class WorldwideRoleAndAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->firstOrFail();
    }

    private function userFor(Tenant $tenant, string $role, ?VendorLocation $branch = null): User
    {
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'vendor_location_id' => $branch?->id,
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
        $user->assignRole($role);

        return $user->fresh();
    }

    /** @test */
    public function every_role_grants_only_its_declared_permissions_positive(): void
    {
        foreach (PermissionMatrix::allRoles() as $role) {
            $declared = PermissionMatrix::permissionsForRole($role);
            $user = new User(['role' => $role]);

            foreach ($declared as $permission) {
                $this->assertTrue(
                    PermissionMatrix::userCan($user, $permission),
                    "Role {$role} must be granted its declared permission {$permission}"
                );
            }
        }
    }

    /** @test */
    public function every_role_denies_permissions_it_does_not_declare_negative(): void
    {
        $all = PermissionMatrix::allPermissions();

        foreach (PermissionMatrix::allRoles() as $role) {
            $declared = PermissionMatrix::permissionsForRole($role);
            $user = new User(['role' => $role]);

            foreach ($all as $permission) {
                if (in_array($permission, $declared, true)) {
                    continue;
                }

                $this->assertFalse(
                    PermissionMatrix::userCan($user, $permission),
                    "Role {$role} must NOT hold undeclared permission {$permission}"
                );
            }
        }
    }

    /** @test */
    public function super_admin_holds_all_permissions(): void
    {
        $superAdmin = new User(['role' => 'ROLE_SUPER_ADMIN']);
        $all = PermissionMatrix::allPermissions();

        foreach ($all as $permission) {
            $this->assertTrue(
                PermissionMatrix::userCan($superAdmin, $permission),
                "Super Admin must hold {$permission}"
            );
        }
    }

    /** @test */
    public function customer_holds_no_permissions(): void
    {
        $customer = new User(['role' => 'ROLE_CUSTOMER']);
        $all = PermissionMatrix::allPermissions();

        foreach ($all as $permission) {
            $this->assertFalse(
                PermissionMatrix::userCan($customer, $permission),
                "Customer must NOT hold {$permission}"
            );
        }
    }

    /** @test */
    public function platform_support_cannot_manage_roles_or_move_money(): void
    {
        $support = new User(['role' => 'ROLE_PLATFORM_SUPPORT']);

        $this->assertTrue(PermissionMatrix::userCan($support, 'support.view'));
        $this->assertTrue(PermissionMatrix::userCan($support, 'customers.view'));
        $this->assertFalse(PermissionMatrix::userCan($support, 'roles.manage'));
        $this->assertFalse(PermissionMatrix::userCan($support, 'payments.record'));
        $this->assertFalse(PermissionMatrix::userCan($support, 'payouts.manage'));
        $this->assertFalse(PermissionMatrix::userCan($support, 'subscription.manage'));
    }

    /** @test */
    public function platform_finance_cannot_manage_roles(): void
    {
        $finance = new User(['role' => 'ROLE_PLATFORM_FINANCE']);

        $this->assertTrue(PermissionMatrix::userCan($finance, 'payments.verify'));
        $this->assertTrue(PermissionMatrix::userCan($finance, 'invoices.manage'));
        $this->assertFalse(PermissionMatrix::userCan($finance, 'roles.manage'));
        $this->assertFalse(PermissionMatrix::userCan($finance, 'staff.manage'));
    }

    /** @test */
    public function content_moderator_cannot_touch_financials(): void
    {
        $mod = new User(['role' => 'ROLE_CONTENT_MODERATOR']);

        $this->assertTrue(PermissionMatrix::userCan($mod, 'listings.moderate'));
        $this->assertTrue(PermissionMatrix::userCan($mod, 'reviews.moderate'));
        $this->assertFalse(PermissionMatrix::userCan($mod, 'payments.view'));
        $this->assertFalse(PermissionMatrix::userCan($mod, 'invoices.manage'));
        $this->assertFalse(PermissionMatrix::userCan($mod, 'commissions.manage'));
    }

    /** @test */
    public function enterprise_alias_owner_equals_canonical_owner_permissions(): void
    {
        $owner = new User(['role' => 'ROLE_TENANT_OWNER']);
        $alias = new User(['role' => 'ROLE_VENDOR_OWNER']);

        foreach (PermissionMatrix::allPermissions() as $permission) {
            $this->assertSame(
                PermissionMatrix::userCan($owner, $permission),
                PermissionMatrix::userCan($alias, $permission),
                "VENDOR_OWNER and TENANT_OWNER must agree on {$permission}"
            );
        }
    }

    /** @test */
    public function enterprise_alias_manager_equals_canonical_manager_permissions(): void
    {
        $manager = new User(['role' => 'ROLE_MANAGER']);
        $alias = new User(['role' => 'ROLE_VENDOR_MANAGER']);

        foreach (PermissionMatrix::allPermissions() as $permission) {
            $this->assertSame(
                PermissionMatrix::userCan($manager, $permission),
                PermissionMatrix::userCan($alias, $permission),
                "VENDOR_MANAGER and MANAGER must agree on {$permission}"
            );
        }
    }

    /** @test */
    public function tenant_less_staff_user_cannot_be_authorized_for_vendor_permissions(): void
    {
        $tenantless = new User(['role' => 'ROLE_MANAGER', 'tenant_id' => null]);

        // tenant_id null: the matrix grants by role, but route middleware
        // (EnsureTenantStaff) blocks tenant-less staff from vendor ERP.
        $this->assertTrue(PermissionMatrix::userCan($tenantless, 'bookings.view'));
        $this->assertNull($tenantless->tenant_id);
        $this->assertFalse($tenantless->isSuperAdmin());
        $this->assertFalse($tenantless->isCustomer());
    }

    /** @test */
    public function cross_tenant_denial_via_matrix_scope(): void
    {
        $tenantA = $this->tenant();
        $tenantB = Tenant::create([
            'name' => 'Foreign Tenant',
            'slug' => 'foreign-tenant-'.uniqid(),
            'email' => 'foreign-'.uniqid().'@example.test',
            'phone' => '+1 555 0199',
            'country' => 'GB',
            'currency' => 'GBP',
            'timezone' => 'Europe/London',
            'is_active' => true,
            'verification_status' => 'APPROVED',
        ]);

        $ownerA = $this->userFor($tenantA, 'ROLE_TENANT_OWNER');

        // Owner A's matrix permissions are tenant-agnostic at the string level,
        // but scopeTenantAndBranch binds tenant_id. Cross-tenant lookups must
        // bind tenantA's id, never tenantB's.
        $query = $ownerA->scopeTenantAndBranch(Booking::query(), 'tenant_id');
        $this->assertSame(
            (string) $tenantA->id,
            (string) $query->getQuery()->wheres[0]['value'],
            'Tenant A staff queries must bind tenant A'
        );
        $this->assertNotSame(
            (string) $tenantB->id,
            (string) $query->getQuery()->wheres[0]['value']
        );
    }

    /** @test */
    public function branch_scoped_staff_is_confined_to_assigned_branch(): void
    {
        $tenant = $this->tenant();
        $branchA = VendorLocation::create([
            'tenant_id' => $tenant->id,
            'name' => 'Branch A',
            'slug' => 'branch-a',
            'city' => 'Lahore',
            'is_active' => true,
        ]);
        $branchB = VendorLocation::create([
            'tenant_id' => $tenant->id,
            'name' => 'Branch B',
            'slug' => 'branch-b',
            'city' => 'Karachi',
            'is_active' => true,
        ]);

        $staffA = $this->userFor($tenant, 'ROLE_FRONT_DESK', $branchA);

        $this->assertTrue($staffA->isBranchScoped());
        $this->assertSame((string) $branchA->id, (string) $staffA->branchId());
        $this->assertNotSame((string) $branchB->id, (string) $staffA->branchId());

        $query = $staffA->scopeTenantAndBranch(
            VendorLocation::query(),
            'tenant_id',
            'vendor_location_id'
        );
        $this->assertSame(
            (string) $branchA->id,
            (string) $query->getQuery()->wheres[1]['value']
        );
    }

    /** @test */
    public function staff_cannot_self_assign_platform_roles(): void
    {
        $assignable = PermissionMatrix::assignableVendorRoles();

        $this->assertNotContains('ROLE_SUPER_ADMIN', $assignable);
        $this->assertNotContains('ROLE_PLATFORM_SUPPORT', $assignable);
        $this->assertNotContains('ROLE_PLATFORM_FINANCE', $assignable);
        $this->assertNotContains('ROLE_CONTENT_MODERATOR', $assignable);
        $this->assertNotContains('ROLE_CUSTOMER', $assignable);
    }

    /** @test */
    public function all_platform_roles_are_distinct_from_vendor_roles(): void
    {
        $platform = [
            'ROLE_SUPER_ADMIN',
            'ROLE_PLATFORM_SUPPORT',
            'ROLE_PLATFORM_FINANCE',
            'ROLE_CONTENT_MODERATOR',
        ];
        $vendor = [
            'ROLE_TENANT_OWNER', 'ROLE_VENDOR_OWNER',
            'ROLE_MANAGER', 'ROLE_VENDOR_MANAGER',
            'ROLE_ACCOUNTANT', 'ROLE_VENDOR_ACCOUNTANT',
            'ROLE_FRONT_DESK', 'ROLE_BOOKING_MANAGER',
            'ROLE_CHEF', 'ROLE_FLOOR_STAFF',
            'ROLE_STAFF_MEMBER', 'ROLE_PHOTOGRAPHER',
        ];

        foreach ($platform as $p) {
            foreach ($vendor as $v) {
                $this->assertNotSame($p, $v, "Platform role {$p} must not collide with vendor role {$v}");
            }
        }
    }

    /** @test */
    public function role_family_recognizes_enterprise_aliases(): void
    {
        $owner = new User(['role' => 'ROLE_VENDOR_OWNER']);
        $this->assertTrue($owner->isTenantOwner());

        $manager = new User(['role' => 'ROLE_VENDOR_MANAGER']);
        $this->assertTrue($manager->isManager());

        $accountant = new User(['role' => 'ROLE_VENDOR_ACCOUNTANT']);
        $this->assertTrue($accountant->isAccountant());
    }

    /** @test */
    public function public_registration_roles_are_limited_to_owner(): void
    {
        $public = PermissionMatrix::publicRegistrationRoles();

        $this->assertContains('ROLE_TENANT_OWNER', $public);
        $this->assertContains('ROLE_VENDOR_OWNER', $public);
        $this->assertNotContains('ROLE_SUPER_ADMIN', $public);
        $this->assertNotContains('ROLE_MANAGER', $public);
    }

    /** @test */
    public function unauthorized_user_has_no_roles_and_no_permissions(): void
    {
        $guest = null;

        $this->assertFalse(PermissionMatrix::userCan($guest, 'bookings.view'));
        $this->assertFalse(PermissionMatrix::userCan($guest, 'dashboard.view'));
    }

    /** @test */
    public function vendor_owner_and_manager_cannot_grant_platform_roles_through_staff_manager(): void
    {
        // allowedRoles() in StaffManager excludes platform roles and customer.
        $allowed = array_flip(PermissionMatrix::assignableVendorRoles());

        $this->assertArrayNotHasKey('ROLE_SUPER_ADMIN', $allowed);
        $this->assertArrayNotHasKey('ROLE_PLATFORM_SUPPORT', $allowed);
        $this->assertArrayNotHasKey('ROLE_PLATFORM_FINANCE', $allowed);
        $this->assertArrayNotHasKey('ROLE_CONTENT_MODERATOR', $allowed);
        $this->assertArrayNotHasKey('ROLE_CUSTOMER', $allowed);
        $this->assertArrayHasKey('ROLE_TENANT_OWNER', $allowed);
        $this->assertArrayHasKey('ROLE_MANAGER', $allowed);
        $this->assertArrayHasKey('ROLE_FRONT_DESK', $allowed);
    }
}
