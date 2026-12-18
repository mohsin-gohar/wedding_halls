<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicAssetPolicyTest extends TestCase
{
    public function test_login_uses_self_hosted_typography_without_a_google_fonts_exception(): void
    {
        config(['app.security_headers_csp' => true]);

        $response = $this->get('/login')->assertOk();
        $response->assertDontSee('fonts.googleapis.com', false)
            ->assertDontSee('fonts.gstatic.com', false);

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertIsString($csp);
        $this->assertStringContainsString("font-src 'self'", $csp);
        $this->assertStringNotContainsString('fonts.googleapis.com', $csp);
        $this->assertStringNotContainsString('fonts.gstatic.com', $csp);
    }
}
