<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Livewire\PublicVendors;
use App\Livewire\VendorMarketplaceListing;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MarketplaceListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MarketplaceListingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function vendor(array $overrides = []): Tenant
    {
        return Tenant::query()->create(array_merge([
            'name' => 'Consent Test Studio',
            'slug' => 'consent-test-studio',
            'is_active' => true,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(),
        ], $overrides));
    }

    private function user(string $role, ?Tenant $tenant = null): User
    {
        return User::factory()->create(['role' => $role, 'tenant_id' => $tenant?->id, 'status' => 'ACTIVE']);
    }

    public function test_owner_consent_and_admin_publish_are_separate_and_owner_can_hide_the_listing(): void
    {
        $this->withoutVite();
        $vendor = $this->vendor();
        $owner = $this->user('ROLE_TENANT_OWNER', $vendor);
        $admin = $this->user('ROLE_SUPER_ADMIN');
        $profile = route('public.vendor-profile', $vendor->slug);

        $this->actingAs($owner)->get(route('vendor.marketplace-listing'))
            ->assertOk()->assertSee('Give permission and request publication');
        Livewire::actingAs($owner)->test(VendorMarketplaceListing::class)
            ->call('requestPublication')->call('requestPublication')
            ->assertHasNoErrors()->assertSee('Pending admin review');
        $vendor->refresh();
        $this->assertFalse($vendor->marketplace_visible);
        $this->assertNotNull($vendor->marketplace_consent_at);
        $this->assertSame(1, AuditLog::query()
            ->where('tenant_id', $vendor->id)
            ->where('user_id', $owner->id)
            ->where('action', 'MARKETPLACE_CONSENT_GRANTED')
            ->count());
        Auth::logout();
        $this->get($profile)->assertNotFound();

        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->set('activeTab', 'vendors')
            ->assertSee('Publish listing')
            ->call('publishVendorListing', $vendor->id, $vendor->marketplace_consent_id)
            ->assertHasNoErrors()->assertSee('Vendor directory listing published.');
        $this->assertTrue($vendor->fresh()->marketplace_visible);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $vendor->id, 'user_id' => $admin->id, 'action' => 'MARKETPLACE_LISTING_PUBLISHED']);

        Auth::logout();
        Livewire::test(PublicVendors::class)->set('search', $vendor->name)->assertSee($vendor->name);
        $this->get($profile)->assertOk();
        $this->get(route('sitemap'))->assertOk()->assertSee($profile, false);

        Livewire::actingAs($owner)->test(VendorMarketplaceListing::class)
            ->call('withdrawPublication')->assertHasNoErrors()->assertSee('Not listed');
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $vendor->id, 'user_id' => $owner->id, 'action' => 'MARKETPLACE_CONSENT_WITHDRAWN']);
        $this->assertNull($vendor->fresh()->marketplace_consent_id);
        Auth::logout();
        Livewire::test(PublicVendors::class)->set('search', $vendor->name)->assertDontSee($vendor->name);
        $this->get($profile)->assertNotFound();
        $this->get(route('sitemap'))->assertOk()->assertDontSee($profile, false);
    }

    public function test_staff_cannot_request_for_a_vendor_and_an_owner_only_changes_their_own_tenant(): void
    {
        $this->withoutVite();
        $target = $this->vendor();
        $other = $this->vendor(['name' => 'Other studio', 'slug' => 'other-studio']);
        $staff = $this->user('ROLE_MANAGER', $target);
        $otherOwner = $this->user('ROLE_TENANT_OWNER', $other);

        $this->actingAs($staff)->get(route('vendor.marketplace-listing'))->assertForbidden();
        Livewire::actingAs($staff)->test(VendorMarketplaceListing::class)->assertForbidden();
        Livewire::actingAs($otherOwner)->test(VendorMarketplaceListing::class)->call('requestPublication')->assertHasNoErrors();

        $this->assertNull($target->fresh()->marketplace_consent_id);
        $this->assertNotNull($other->fresh()->marketplace_consent_id);

        try {
            app(MarketplaceListingService::class)->publish($otherOwner, $other->id, $other->fresh()->marketplace_consent_id);
            $this->fail('The owner cannot approve publication.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertFalse($other->fresh()->marketplace_visible);
    }

    public function test_admin_cannot_publish_without_current_consent_and_verification(): void
    {
        $this->withoutVite();
        $vendor = $this->vendor(['verification_status' => 'PENDING']);
        $owner = $this->user('ROLE_TENANT_OWNER', $vendor);
        $admin = $this->user('ROLE_SUPER_ADMIN');
        $service = app(MarketplaceListingService::class);

        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('publishVendorListing', $vendor->id, 'no-consent')->assertHasErrors(['listing']);
        $service->requestPublication($owner);
        $first = $vendor->fresh()->marketplace_consent_id;
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('publishVendorListing', $vendor->id, $first)->assertHasErrors(['listing'])
            ->call('approveVendor', $vendor->id);
        $this->assertFalse($vendor->fresh()->marketplace_visible);

        $service->withdrawPublication($owner);
        $service->requestPublication($owner);
        $current = $vendor->fresh()->marketplace_consent_id;
        $this->assertNotSame($first, $current);
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('publishVendorListing', $vendor->id, $first)->assertHasErrors(['listing'])
            ->call('publishVendorListing', $vendor->id, $current)->assertHasNoErrors()
            ->call('removeVendorListing', $vendor->id)->assertHasNoErrors()
            ->call('publishVendorListing', $vendor->id, $current)->assertHasErrors(['listing']);
        $this->assertNull($vendor->fresh()->marketplace_consent_id);
        $this->assertFalse($vendor->fresh()->marketplace_visible);
    }
}
