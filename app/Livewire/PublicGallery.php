<?php

namespace App\Livewire;

use App\Models\Hall;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.public', ['title' => 'Photo Gallery — Riwaj Grand Pakistan'])]
class PublicGallery extends Component
{
    public string $activeCategory = 'ALL'; // ALL, PHOTOS, VIDEOS

    public function setCategory(string $category)
    {
        $this->activeCategory = in_array($category, ['ALL', 'PHOTOS', 'VIDEOS'], true) ? $category : 'ALL';
    }

    public function render()
    {
        $halls = Hall::publicVisible()
            ->whereHas('tenant', fn ($tenant) => $tenant->marketplaceVisible())
            ->with('venue')->get();

        return view('livewire.public-gallery', [
            'halls' => $halls,
        ]);
    }
}
