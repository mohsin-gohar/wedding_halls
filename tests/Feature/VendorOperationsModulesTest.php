<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VendorOperationsModulesTest extends TestCase
{
    use RefreshDatabase;

    public static function modules(): array
    {
        return [
            ['transport', 'vendor.fleet', 'Fleet &amp; Dispatch'],
            ['travel-hospitality', 'vendor.room-inventory', 'Room Inventory'],
            ['clothing-fashion', 'vendor.measurement-templates', 'Measurement Templates'],
        ];
    }

    #[DataProvider('modules')]
    public function test_module_is_reachable_from_operations_and_rejects_other_categories(string $slug, string $route, string $label): void
    {
        $owner = $this->owner($slug);
        $wrongCategory = $this->owner($slug === 'transport' ? 'clothing-fashion' : 'transport');
        $href = route($route);
        $this->get($href)->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('vendor.operations'))->assertOk()->assertSee($href)->assertSee($label, false);
        $this->get($href)->assertOk();
        $this->actingAs($wrongCategory)->get($href)->assertForbidden();
    }

    private function owner(string $slug): User
    {
        $category = VendorCategory::firstOrCreate(['slug' => $slug], ['name' => Str::headline($slug)]);
        $token = Str::lower(Str::random(10));
        $tenant = Tenant::create([
            'name' => Str::headline($slug), 'slug' => $token, 'email' => $token.'@example.test',
            'vendor_category_id' => $category->id, 'is_active' => true, 'subscription_status' => 'ACTIVE',
            'verification_status' => 'APPROVED', 'subscription_expires_at' => now()->addMonth(),
        ]);

        return User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
    }
}
