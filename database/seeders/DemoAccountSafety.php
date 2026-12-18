<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoAccountSafety
{
    public static function assertLocal(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo seeding is permitted only in local or testing environments.');
        }
    }

    public static function passwordHash(string $key = 'DEMO_PASSWORD'): string
    {
        $configured = env($key);

        return Hash::make(is_string($configured) && $configured !== '' ? $configured : Str::random(48));
    }
}
