<?php

namespace Tests\Feature;

use App\Livewire\Auth\Register;
use App\Models\Hall;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VendorRegistrationCurrencyTest extends TestCase
{
    use RefreshDatabase;

    public static function countries(): array
    {
        return [
            'UAE' => ['AE', 'Dubai', 'AED', 1250.75],
            'Pakistan' => ['PK', 'Karachi', 'PKR', 12500.75],
        ];
    }

    #[DataProvider('countries')]
    public function test_registration_persists_selected_country_currency_and_entered_amount(string $country, string $city, string $currency, float $rent): void
    {
        config(['localization.default_country' => 'PK', 'localization.default_currency' => 'PKR', 'platform.billing_enabled' => false]);
        Role::findOrCreate('ROLE_TENANT_OWNER', 'web');

        Livewire::test(Register::class)
            ->set('country', $country)
            ->assertSee('Standard Base Shift Rental ('.$currency.')')
            ->assertSet('baseRent', null)
            ->set('hallName', 'Synthetic Wedding Venue')
            ->set('ownerName', 'Synthetic Owner')
            ->set('email', 'signup@example.test')
            ->set('phone', '+92 300 1234567')
            ->set('city', $city)
            ->set('capacity', 300)
            ->set('baseRent', $rent)
            ->set('password', 'synthetic-password')
            ->set('password_confirmation', 'synthetic-password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('hall.media'));

        $tenant = Tenant::where('email', 'signup@example.test')->firstOrFail();
        $this->assertSame($country, $tenant->country);
        $this->assertSame($currency, $tenant->currency);
        $this->assertSame('TRIAL', $tenant->subscription_status);
        $this->assertSame('PENDING', $tenant->verification_status);

        $hall = Hall::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame($rent, (float) $hall->base_rent);
        $this->assertNull($hall->description);
        $this->assertFalse($hall->has_air_conditioning);
        $this->assertFalse($hall->has_generator_backup);
        $this->assertFalse($hall->has_bridal_room);

        // Synthetic approval only: check the actual newly registered hall's
        // public detail, not a manually constructed AED tenant fixture.
        $tenant->update(['verification_status' => 'APPROVED']);
        $hall->update(['listing_status' => Hall::LISTING_STATUS_LISTED]);
        $this->get(route('hall.showcase', $hall->slug))
            ->assertOk()
            ->assertSee($currency.' '.number_format($rent, 2, '.', ','))
            ->assertSee('No venue description has been provided.')
            ->assertDontSee('500 kVA Caterpillar');
    }

    public function test_unconfigured_country_is_rejected(): void
    {
        Livewire::test(Register::class)
            ->set('country', 'ZZ')
            ->set('hallName', 'Synthetic Invalid Venue')
            ->set('ownerName', 'Synthetic Owner')
            ->set('email', 'invalid@example.test')
            ->set('phone', '+92 300 1234567')
            ->set('city', 'Test City')
            ->set('capacity', 300)
            ->set('baseRent', 15000)
            ->set('password', 'synthetic-password')
            ->set('password_confirmation', 'synthetic-password')
            ->call('register')
            ->assertHasErrors(['country']);

        $this->assertDatabaseMissing('tenants', ['email' => 'invalid@example.test']);
    }
}
