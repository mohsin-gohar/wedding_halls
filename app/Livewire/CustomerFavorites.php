<?php

namespace App\Livewire;

use App\Models\VendorFavorite;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Customer's private vendor shortlist. Every query is scoped to the
 * signed-in customer; no other customer's favorites are ever readable.
 */
#[Layout('components.layouts.public', ['title' => 'Saved Vendors — Riwaj Grand'])]
class CustomerFavorites extends Component
{
    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->isCustomer()) {
            abort(403, 'Unauthorized.');
        }
    }

    public function remove(string $tenantId): void
    {
        $user = Auth::user();
        abort_unless($user && $user->isCustomer(), 403);

        VendorFavorite::query()
            ->where('customer_id', $user->id)
            ->where('tenant_id', $tenantId)
            ->delete();
    }

    public function render()
    {
        $favorites = VendorFavorite::query()
            ->where('customer_id', Auth::id())
            ->with(['tenant.vendorCategory'])
            ->latest()
            ->get();

        return view('livewire.customer-favorites', ['favorites' => $favorites]);
    }
}
