<?php

namespace Tests\Feature;

use App\Livewire\PublicVendors;
use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicVendorVerifiedFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_verified_only_filter_shows_only_verified_vendors(): void
    {
        $category = VendorCategory::query()->where('is_active', true)->firstOrFail();

        $base = [
            'city' => 'Lahore',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ];

        Tenant::create(array_merge($base, [
            'name' => 'KYC Verified Studio',
            'slug' => 'kyc-verified-studio-'.uniqid(),
            'email' => 'kyc-verified-'.uniqid().'@example.pk',
            'verified_at' => now(),
        ]));

        Tenant::create(array_merge($base, [
            'name' => 'Unverified Listing',
            'slug' => 'unverified-listing-'.uniqid(),
            'email' => 'unverified-'.uniqid().'@example.pk',
            'verified_at' => null,
        ]));

        Livewire::test(PublicVendors::class)
            ->set('verified', '1')
            ->assertSee('KYC Verified Studio')
            ->assertDontSee('Unverified Listing');
    }
}
