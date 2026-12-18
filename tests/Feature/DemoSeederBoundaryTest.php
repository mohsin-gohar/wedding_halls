<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoVenuesSeeder;
use Database\Seeders\VendorEcosystemSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DemoSeederBoundaryTest extends TestCase
{
    public static function disallowedSeeders(): iterable
    {
        foreach (['staging', 'production'] as $environment) {
            foreach ([DatabaseSeeder::class, DemoVenuesSeeder::class, VendorEcosystemSeeder::class] as $seeder) {
                yield [$environment, $seeder];
            }
        }
    }

    #[DataProvider('disallowedSeeders')]
    public function test_demo_seeding_refuses_shared_environments_before_touching_data(string $environment, string $seeder): void
    {
        $this->app->instance('env', $environment);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Demo seeding is permitted only in local or testing environments.');

        (new $seeder)->run();
    }
}
