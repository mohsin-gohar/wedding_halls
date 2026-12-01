<?php

namespace Tests\Unit;

use App\Models\Tenant;
use App\Support\TenantBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TenantBrand::for() dereferences the vendorCategory relation, so this needs a
 * booted application and a migrated database (P1-01). It stays in tests/Unit
 * because it exercises a pure support class, but it is a Laravel test.
 */
class TenantBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_stored_brand_colors_fall_back_to_safe_defaults(): void
    {
        $tenant = new Tenant([
            'name' => 'Safe Theme Vendor',
            // logo/cover_image are real columns; website_settings only carries
            // the colour overrides.
            'logo' => 'javascript:alert(1)',
            'cover_image' => 'https://cdn.example.test/vendor-cover.jpg',
            'website_settings' => [
                'primary_color' => '#171513; background-image:url(https://attacker.invalid/x)',
                'secondary_color' => 'red',
                'accent_color' => '#AABBCC',
            ],
        ]);

        $brand = TenantBrand::for($tenant);

        $this->assertSame('#171513', $brand->primaryColor);
        $this->assertSame('#24211E', $brand->secondaryColor);
        $this->assertSame('#AABBCC', $brand->accentColor);
        $this->assertNull($brand->logo);
        $this->assertSame('https://cdn.example.test/vendor-cover.jpg', $brand->coverImage);
    }
}
