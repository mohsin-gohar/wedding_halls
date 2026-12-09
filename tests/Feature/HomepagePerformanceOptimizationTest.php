<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepagePerformanceOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_prioritizes_the_responsive_hero_lcp_image(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('rel="preload"', false)
            ->assertSee('imagesrcset=', false)
            ->assertSee('imagesizes="100vw"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('loading="eager"', false)
            ->assertSee('srcset="https://images.unsplash.com/', false)
            ->assertSee('sizes="100vw"', false)
            ->assertSee('width="1600"', false)
            ->assertSee('height="1034"', false);
    }

    public function test_secondary_hero_slides_are_deferred_until_they_become_active(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('data-src="https://images.unsplash.com/', false)
            ->assertSee('data-srcset="https://images.unsplash.com/', false)
            ->assertSee('image.dataset.loading', false)
            ->assertSee('image.addEventListener(\'load\'', false)
            ->assertSee('10000);', false);
    }

    public function test_google_fonts_use_optional_display_to_limit_late_layout_shifts(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('fonts.googleapis.com/css2?', false)
            ->assertSee('display=optional', false)
            ->assertDontSee('display=swap', false);
    }
}
