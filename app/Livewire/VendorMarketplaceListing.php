<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\MarketplaceListingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app', ['title' => 'Marketplace Listing — Vendor ERP'])]
class VendorMarketplaceListing extends Component
{
    public ?string $feedback = null;

    public function requestPublication(): void
    {
        app(MarketplaceListingService::class)->requestPublication($this->owner());
        $this->feedback = 'Listing consent saved. Only an administrator can approve marketplace discovery of your profile and eligible halls.';
    }

    public function withdrawPublication(): void
    {
        app(MarketplaceListingService::class)->withdrawPublication($this->owner());
        $this->feedback = 'Your directory listing is hidden from marketplace discovery and any pending request was withdrawn. Individually published hall pages remain public.';
    }

    public function render()
    {
        $tenant = app(MarketplaceListingService::class)->ownerListing($this->owner());
        $isPublic = $tenant->marketplace_visible && $tenant->newQuery()->whereKey($tenant->id)->publicVisible()->exists();

        return view('livewire.vendor-marketplace-listing', compact('tenant', 'isPublic'));
    }

    private function owner(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
