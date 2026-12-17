<?php

namespace Tests\Feature;

use App\Livewire\HelpCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class HelpCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_help_center_is_public_searchable_and_links_only_to_real_routes(): void
    {
        $this->get(route('help'))->assertOk();

        Livewire::test(HelpCenter::class)
            ->set('search', 'checklist templates')
            ->assertSee('Plan a multi-function wedding')
            ->set('search', 'subscription renewal')
            ->assertSee('Subscription renewal and cash payment instructions')
            ->set('search', 'not-a-real-guide')
            ->assertSee('No guides match your search.');

        $articles = (array) config('help.articles');
        foreach ($articles as $article) {
            $this->assertTrue(Route::has($article['route'] ?? 'home'), 'Missing route '.($article['route'] ?? ''));
        }
    }

    public function test_contextual_help_links_exist(): void
    {
        $this->get(route('public.vendor-recruitment'))->assertOk()->assertSee(route('help'));
    }
}
