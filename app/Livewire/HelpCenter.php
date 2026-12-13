<?php

namespace App\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.public', ['title' => 'Help Center — Riwaj Grand'])]
class HelpCenter extends Component
{
    #[Url(as: 'search')]
    public string $search = '';

    public string $category = 'ALL';

    public function render()
    {
        $articles = (array) config('help.articles', []);
        $search = mb_strtolower(trim($this->search));
        $category = $this->category;

        $filtered = collect($articles)
            ->when($category !== 'ALL', fn ($items) => $items->where('category', $category))
            ->filter(function (array $article) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                $haystack = mb_strtolower(implode(' ', [
                    $article['title'] ?? '',
                    $article['summary'] ?? '',
                    $article['body'] ?? '',
                    implode(' ', $article['keywords'] ?? []),
                ]));

                return str_contains($haystack, $search);
            })
            ->values();

        return view('livewire.help-center', [
            'articles' => $filtered,
            'categories' => collect($articles)->pluck('category')->unique()->sort()->values(),
            'faqs' => collect((array) config('help.faqs', []))
                ->filter(fn (array $faq): bool => $search === ''
                    || str_contains(mb_strtolower($faq['question'].' '.$faq['answer']), $search))
                ->values(),
        ]);
    }
}
