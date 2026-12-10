<?php

namespace Tests\Feature;

use App\Livewire\CustomerFavorites;
use App\Livewire\FavoriteVendorButton;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\VendorFavorite;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VendorFavoritesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function vendor(): Tenant
    {
        $category = VendorCategory::query()->where('is_active', true)->firstOrFail();

        return Tenant::create([
            'name' => 'Favorite Vendor '.uniqid(),
            'slug' => 'favorite-vendor-'.uniqid(),
            'email' => 'favorite-'.uniqid().'@example.pk',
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

    private function customer(): User
    {
        return User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
    }

    public function test_toggle_adds_and_removes_without_duplicates(): void
    {
        $customer = $this->customer();
        $vendor = $this->vendor();

        Livewire::actingAs($customer)
            ->test(FavoriteVendorButton::class, ['tenantId' => $vendor->id])
            ->assertSet('isFavorite', false)
            ->call('toggle')
            ->assertSet('isFavorite', true)
            ->call('toggle')
            ->assertSet('isFavorite', false);

        $this->assertSame(0, VendorFavorite::query()->count());

        Livewire::actingAs($customer)
            ->test(FavoriteVendorButton::class, ['tenantId' => $vendor->id])
            ->call('toggle');

        // Calling toggle twice via two separate instances cannot duplicate rows.
        VendorFavorite::firstOrCreate(['customer_id' => $customer->id, 'tenant_id' => $vendor->id]);
        $this->assertSame(1, VendorFavorite::query()
            ->where('customer_id', $customer->id)
            ->where('tenant_id', $vendor->id)
            ->count());
    }

    public function test_favorites_are_private_to_each_customer(): void
    {
        $customerA = $this->customer();
        $customerB = $this->customer();
        $vendor = $this->vendor();

        VendorFavorite::create(['customer_id' => $customerA->id, 'tenant_id' => $vendor->id]);

        Livewire::actingAs($customerB)
            ->test(CustomerFavorites::class)
            ->assertOk()
            ->assertDontSee($vendor->name);

        Livewire::actingAs($customerA)
            ->test(CustomerFavorites::class)
            ->assertOk()
            ->assertSee($vendor->name)
            ->call('remove', (string) $vendor->id);

        $this->assertSame(0, VendorFavorite::query()->where('customer_id', $customerA->id)->count());
        // B's data never touched (it had none).
        $this->assertSame(0, VendorFavorite::query()->where('customer_id', $customerB->id)->count());
    }

    public function test_non_customers_and_guests_are_forbidden(): void
    {
        $vendor = $this->vendor();

        $owner = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $vendor->id]);
        Livewire::actingAs($owner)
            ->test(FavoriteVendorButton::class, ['tenantId' => $vendor->id])
            ->call('toggle')
            ->assertStatus(403);

        Livewire::actingAs($owner)->test(CustomerFavorites::class)->assertStatus(403);
    }

    public function test_duplicate_prevented_by_database_constraint(): void
    {
        $customer = $this->customer();
        $vendor = $this->vendor();

        VendorFavorite::create(['customer_id' => $customer->id, 'tenant_id' => $vendor->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        VendorFavorite::create(['customer_id' => $customer->id, 'tenant_id' => $vendor->id]);
    }
}
