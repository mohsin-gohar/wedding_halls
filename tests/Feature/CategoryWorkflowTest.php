<?php

namespace Tests\Feature;

use App\Livewire\VendorCategoryOperations;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\CategoryWorkflowService;
use App\Support\CategoryWorkflows;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Category-specific operations engine: per-category stages, forward-only
 * transitions, tenant isolation, permission checks and auditability.
 */
class CategoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function tenant(string $categorySlug = 'photography'): Tenant
    {
        $category = VendorCategory::query()->where('slug', $categorySlug)->firstOrFail();

        return Tenant::create([
            'name' => 'Workflow Vendor '.uniqid(),
            'slug' => 'workflow-vendor-'.uniqid(),
            'email' => 'workflow-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
    }

    private function staff(Tenant $tenant, string $role = 'ROLE_TENANT_OWNER'): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    private function booking(Tenant $tenant, User $customer): ServiceBooking
    {
        return ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'vendor_category_id' => $tenant->vendor_category_id,
            'customer_id' => $customer->id,
            'booking_reference' => 'WF-'.strtoupper(substr(uniqid(), -8)),
            'event_name' => 'Workflow event',
            'event_date' => now()->addDays(15)->toDateString(),
            'quoted_amount' => 50000,
            'status' => 'ACCEPTED',
            'payment_status' => 'UNPAID',
        ]);
    }

    public function test_each_category_has_its_own_stage_definitions(): void
    {
        $photography = CategoryWorkflows::stages('photography');
        $transport = CategoryWorkflows::stages('transport');

        $this->assertContains('SHOOTING', $photography);
        $this->assertContains('DISPATCHED', $transport);
        $this->assertNotContains('SHOOTING', $transport);
        $this->assertNotSame($photography, $transport);

        // Wedding halls keep their own ERP; no generic workflow is forced on them.
        $this->assertNull(CategoryWorkflows::for('wedding-halls'));

        // 13 non-hall categories are configured.
        $this->assertCount(13, CategoryWorkflows::WORKFLOWS);
    }

    public function test_transition_is_forward_only_and_audited(): void
    {
        $tenant = $this->tenant('photography');
        $owner = $this->staff($tenant);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $booking = $this->booking($tenant, $customer);

        $service = app(CategoryWorkflowService::class);

        $updated = $service->transition($booking, 'SHOOTING', $owner);
        $this->assertSame('SHOOTING', $updated->workflow_stage);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CATEGORY_WORKFLOW_TRANSITION',
            'entity_id' => (string) $booking->id,
        ]);

        // Backward transition rejected.
        try {
            $service->transition($booking->fresh(), 'BOOKED', $owner);
            $this->fail('Backward workflow transition must be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('forward', $e->getMessage());
        }

        // Unknown stage rejected.
        try {
            $service->transition($booking->fresh(), 'NOT_A_STAGE', $owner);
            $this->fail('Unknown stage must be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Unknown workflow stage', $e->getMessage());
        }
    }

    public function test_cross_tenant_and_unauthorized_operations_are_blocked(): void
    {
        $tenantA = $this->tenant('photography');
        $tenantB = $this->tenant('photography');
        $ownerA = $this->staff($tenantA);
        $ownerB = $this->staff($tenantB);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $bookingA = $this->booking($tenantA, $customer);

        $service = app(CategoryWorkflowService::class);

        $this->expectException(HttpException::class);
        $service->transition($bookingA, 'SHOOTING', $ownerB);
    }

    public function test_assignment_is_tenant_scoped_and_schedule_is_persisted(): void
    {
        $tenant = $this->tenant('transport');
        $owner = $this->staff($tenant);
        $staff = $this->staff($tenant, 'ROLE_STAFF_MEMBER');
        $otherTenant = $this->tenant('transport');
        $otherStaff = $this->staff($otherTenant);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $booking = $this->booking($tenant, $customer);

        $service = app(CategoryWorkflowService::class);

        $assigned = $service->assign($booking, (int) $staff->id, $owner);
        $this->assertSame((int) $staff->id, (int) $assigned->assigned_user_id);

        $scheduled = $service->schedule($booking->fresh(), '2026-12-20 18:00', $owner);
        $this->assertSame('2026-12-20 18:00', $scheduled->scheduled_at->format('Y-m-d H:i'));

        try {
            $service->assign($booking->fresh(), (int) $otherStaff->id, $owner);
            $this->fail('Assigning staff from another tenant must be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('staff of this business', $e->getMessage());
        }
    }

    public function test_livewire_page_renders_for_vendor_and_rejects_cross_tenant_manage(): void
    {
        $tenant = $this->tenant('beauty-bridal');
        $owner = $this->staff($tenant);
        $otherTenant = $this->tenant('beauty-bridal');
        $otherOwner = $this->staff($otherTenant);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $booking = $this->booking($tenant, $customer);

        Livewire::actingAs($owner)
            ->test(VendorCategoryOperations::class)
            ->assertOk()
            ->assertSee('Bridal Appointments')
            ->call('openBooking', (string) $booking->id)
            ->set('stageInput', 'TRIAL')
            ->call('updateStage')
            ->assertSet('errorMessage', null);

        $this->assertSame('TRIAL', $booking->fresh()->workflow_stage);

        // Another tenant's owner cannot open this booking at all (tenant scoping).
        Livewire::actingAs($otherOwner)
            ->test(VendorCategoryOperations::class)
            ->call('openBooking', (string) $booking->id)
            ->assertStatus(404);
    }
}
