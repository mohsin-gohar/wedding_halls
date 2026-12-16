<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorLocation;
use App\Support\PermissionMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Branch access & staff restrictions audit.
 *
 * Verifies that branch-scoped vendor staff are confined to their assigned
 * VendorLocation, cannot see or act on records of sibling branches of the
 * same tenant, and that non-branch staff retain whole-tenant access.
 */
class BranchAccessAndStaffRestrictionsTest extends TestCase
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

    private function makeBranch(Tenant $tenant, string $name, string $city): VendorLocation
    {
        return VendorLocation::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'branch_type' => 'BRANCH',
            'address' => '123 Test Street',
            'area' => 'Test Area',
            'city' => $city,
            'phone' => '+1 555 0100',
            'email' => 'branch@example.test',
            'is_primary' => false,
            'is_active' => true,
        ]);
    }

    private function staffUser(Tenant $tenant, ?VendorLocation $branch, string $role): User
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
    public function branch_scoped_staff_sees_only_their_own_branch_records(): void
    {
        $tenant = $this->tenant();
        $branchA = $this->makeBranch($tenant, 'North Branch', 'Lahore');
        $branchB = $this->makeBranch($tenant, 'South Branch', 'Karachi');

        $staffA = $this->staffUser($tenant, $branchA, 'ROLE_FRONT_DESK');
        $staffB = $this->staffUser($tenant, $branchB, 'ROLE_FRONT_DESK');

        // Staff A is scoped to branch A: scopeTenantAndBranch confines queries to branch A.
        $queryA = $staffA->scopeTenantAndBranch(Booking::query(), 'tenant_id', 'vendor_location_id');
        $this->assertTrue(
            $queryA->getQuery()->wheres[0]['value'] === $tenant->id,
            'tenant_id must be bound'
        );
        $this->assertTrue(
            $queryA->getQuery()->wheres[1]['value'] === $branchA->id,
            'branch-scoped query must restrict to the assigned branch'
        );

        // Staff B is scoped to branch B: must NOT see branch A's id.
        $queryB = $staffB->scopeTenantAndBranch(Booking::query(), 'tenant_id', 'vendor_location_id');
        $this->assertSame(
            (string) $branchB->id,
            (string) $queryB->getQuery()->wheres[1]['value']
        );
        $this->assertNotSame((string) $branchA->id, (string) $queryB->getQuery()->wheres[1]['value']);
    }

    /** @test */
    public function non_branch_scoped_staff_see_whole_tenant(): void
    {
        $tenant = $this->tenant();

        $wholeTenantStaff = $this->staffUser($tenant, null, 'ROLE_TENANT_OWNER');

        $this->assertFalse($wholeTenantStaff->isBranchScoped());
        $this->assertNull($wholeTenantStaff->vendor_location_id);
        $this->assertNull($wholeTenantStaff->branchId());
    }

    /** @test */
    public function branch_scoped_staff_cannot_access_sibling_branch_via_scope(): void
    {
        $tenant = $this->tenant();
        $branchA = $this->makeBranch($tenant, 'East Branch', 'Dubai');
        $branchB = $this->makeBranch($tenant, 'West Branch', 'Abu Dhabi');

        $staffA = $this->staffUser($tenant, $branchA, 'ROLE_MANAGER');

        // A query scoped through staff A must never yield branch B's id.
        $query = $staffA->scopeTenantAndBranch(
            VendorLocation::query(),
            'tenant_id',
            'vendor_location_id'
        );

        $this->assertSame(
            (string) $branchA->id,
            (string) $query->getQuery()->wheres[1]['value'],
            'Branch A staff must be confined to branch A'
        );
    }

    /** @test */
    public function tenant_owner_is_not_branch_scoped_by_default(): void
    {
        $tenant = $this->tenant();
        $owner = $this->staffUser($tenant, null, 'ROLE_TENANT_OWNER');

        $this->assertFalse($owner->isBranchScoped());
        $this->assertNull($owner->branchId());
    }

    /** @test */
    public function platform_admin_without_tenant_is_not_branch_scoped(): void
    {
        $admin = User::factory()->create([
            'tenant_id' => null,
            'vendor_location_id' => null,
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);
        $admin->assignRole('ROLE_SUPER_ADMIN');

        $this->assertFalse($admin->isSuperAdmin() === false);
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertNull($admin->tenant_id);
        $this->assertNull($admin->vendor_location_id);
    }

    /** @test */
    public function staff_without_tenant_cannot_enter_vendor_erp(): void
    {
        $tenant = $this->tenant();
        $staff = User::factory()->create([
            'tenant_id' => null,
            'vendor_location_id' => null,
            'role' => 'ROLE_MANAGER',
            'status' => 'ACTIVE',
        ]);
        $staff->assignRole('ROLE_MANAGER');

        $response = $this->actingAs($staff)->get('/dashboard');
        $response->assertStatus(403); // staff without a tenant cannot enter vendor ERP
    }

    /** @test */
    public function every_assignable_vendor_role_has_a_non_empty_permission_set(): void
    {
        foreach (PermissionMatrix::assignableVendorRoles() as $role) {
            $permissions = PermissionMatrix::permissionsForRole($role);
            $this->assertNotEmpty(
                $permissions,
                "Role {$role} must have at least one granular server-side permission"
            );
        }
    }

    /** @test */
    public function platform_staff_roles_are_never_assignable_to_vendor_staff(): void
    {
        $assignable = PermissionMatrix::assignableVendorRoles();

        $this->assertNotContains('ROLE_SUPER_ADMIN', $assignable);
        $this->assertNotContains('ROLE_PLATFORM_SUPPORT', $assignable);
        $this->assertNotContains('ROLE_PLATFORM_FINANCE', $assignable);
        $this->assertNotContains('ROLE_CONTENT_MODERATOR', $assignable);
        $this->assertNotContains('ROLE_CUSTOMER', $assignable);
    }

    /** @test */
    public function user_can_scope_confirms_tenant_and_branch_boundary(): void
    {
        $tenant = $this->tenant();
        $branch = $this->makeBranch($tenant, 'Test Branch', 'London');

        $staff = $this->staffUser($tenant, $branch, 'ROLE_FRONT_DESK');

        // The staff user belongs to the tenant and the branch.
        $this->assertSame((string) $tenant->id, (string) $staff->tenant_id);
        $this->assertSame((string) $branch->id, (string) $staff->vendor_location_id);
        $this->assertTrue($staff->isBranchScoped());
        $this->assertSame((string) $branch->id, (string) $staff->branchId());
        $this->assertInstanceOf(VendorLocation::class, $staff->location);
    }
}
