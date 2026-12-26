<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebSecurityHeaderCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_secure_guest_portal_redirects_include_hardening_headers(): void
    {
        foreach (['/admin/dashboard', '/customer/dashboard', '/vendor/dashboard'] as $path) {
            $this->get('https://localhost'.$path)
                ->assertRedirect()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload')
                ->assertHeader('Content-Security-Policy');
        }
    }
}
