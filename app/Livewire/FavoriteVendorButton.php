<?php

namespace App\Livewire;

use App\Models\VendorFavorite;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Favorite/shortlist toggle for a single vendor.
 * Guests get a sign-in link; customers only ever mutate their own rows.
 */
class FavoriteVendorButton extends Component
{
    public string $tenantId = '';

    public bool $isFavorite = false;

    public function mount(string $tenantId): void
    {
        $this->tenantId = $tenantId;

        if (Auth::check() && Auth::user()->isCustomer()) {
            $this->isFavorite = VendorFavorite::isFavorite((int) Auth::id(), $tenantId);
        }
    }

    public function toggle(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->isCustomer()) {
            abort(403, 'Only signed-in customers can save favorites.');
        }

        $this->isFavorite = VendorFavorite::toggle((int) $user->id, $this->tenantId);
    }

    public function render()
    {
        return view('livewire.favorite-vendor-button');
    }
}
