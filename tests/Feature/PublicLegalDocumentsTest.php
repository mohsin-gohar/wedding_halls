<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicLegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_additional_legal_documents_are_published(): void
    {
        $pages = [
            'public.policies.vendor-agreement' => ['Vendor Agreement', 'Commission Policy'],
            'public.policies.commission-policy' => ['Commission Policy', 'Rate Snapshot'],
            'public.policies.subscription-terms' => ['Subscription Terms', 'Free Listing', 'Starter', 'Growth', 'Professional', 'Enterprise'],
            'public.policies.customer-booking-terms' => ['Customer Booking Terms', 'CASH ONLY'],
        ];

        foreach ($pages as $route => $needles) {
            $response = $this->get(route($route))->assertOk();
            foreach ($needles as $needle) {
                $response->assertSee($needle, false);
            }
            // Honest owner/legal review posture; no invented legal claims.
            $response->assertSee('Not legal advice', false);
            // Cash-only invariant referenced, not contradicted.
            $response->assertDontSee('credit/debit card checkout is accepted', false);
        }
    }
}
