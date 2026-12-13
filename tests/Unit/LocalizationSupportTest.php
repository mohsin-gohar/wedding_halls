<?php

namespace Tests\Unit;

use App\Support\Localization;
use Tests\TestCase;

class LocalizationSupportTest extends TestCase
{
    public function test_defaults_preserve_pakistan_launch_behavior(): void
    {
        config([
            'localization.default_country' => 'PK',
            'localization.default_currency' => 'PKR',
            'app.timezone' => 'Asia/Karachi',
            'app.locale' => 'en',
        ]);

        $this->assertSame('PK', Localization::country());
        $this->assertSame('PKR', Localization::currency());
        $this->assertSame('Asia/Karachi', Localization::timezone());
        $this->assertSame('+92', Localization::countryProfile()['phone_code']);
        $this->assertSame('PKR 1,250.50', Localization::formatMoney(1250.5));
    }

    public function test_country_currency_and_timezone_are_configuration_driven_not_hardcoded(): void
    {
        config([
            'localization.default_country' => 'AE',
            'localization.default_currency' => 'PKR',
            'app.timezone' => 'Asia/Dubai',
        ]);
        app()->setLocale('ur');

        $this->assertSame('AED', Localization::currency()); // country profile wins over stale default
        $this->assertSame('Asia/Dubai', Localization::timezone());
        $this->assertSame('ur', Localization::locale());
        $this->assertTrue(Localization::supportsCurrency('USD'));
        $this->assertFalse(Localization::supportsCurrency('XYZ'));
    }

    public function test_tenant_currency_is_respected_only_when_supported(): void
    {
        config(['localization.default_country' => 'PK']);

        $this->assertSame('USD', Localization::currency('USD'));
        $this->assertSame('usd', strtolower(Localization::currency('usd')));
        $this->assertSame('PKR', Localization::currency('NOT-A-CURRENCY'));
        $this->assertSame('USD 2,000.00', Localization::formatMoney(2000, 'USD'));
    }
}
