<?php

namespace Tests\Unit;

use App\Support\AccessibleColor;
use Tests\TestCase;

class AccessibleColorTest extends TestCase
{
    public function test_gold_fails_text_contrast_on_ivory(): void
    {
        $this->assertLessThan(4.5, AccessibleColor::contrast('#C6A15B', '#F8F5EF'));
    }

    public function test_on_light_returns_a_contrast_safe_accent(): void
    {
        $safe = AccessibleColor::onLight('#C6A15B', '#F8F5EF', 4.5);

        $this->assertGreaterThanOrEqual(4.5, AccessibleColor::contrast($safe, '#F8F5EF'));
    }

    public function test_on_dark_returns_a_contrast_safe_accent(): void
    {
        $safe = AccessibleColor::onDark('#24211E', '#171513', 4.5);

        $this->assertGreaterThanOrEqual(4.5, AccessibleColor::contrast($safe, '#171513'));
    }

    public function test_identical_colours_have_unit_contrast(): void
    {
        $this->assertSame(1.0, AccessibleColor::contrast('#171513', '#171513'));
    }
}
