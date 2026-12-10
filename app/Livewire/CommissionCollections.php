<?php

namespace App\Livewire;

use App\Models\CommissionCollection;
use App\Models\Tenant;
use App\Services\CommissionCollectionService;
use App\Services\PlatformRevenueService;
use App\Support\PermissionMatrix;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Platform commission cash collection. Authorized platform finance staff
 * (commissions.manage) record claimed CASH receipts; verification confirms
 * physical money was actually received. Only verified rows count as
 * collected revenue. No non-cash payment method exists here.
 */
#[Layout('components.layouts.app', ['title' => 'Commission Collections — Riwaj Grand'])]
class CommissionCollections extends Component
{
    public string $tenantId = '';

    public string $amount = '';

    public string $transactionReference = '';

    public string $notes = '';

    public function mount(): void
    {
        abort_unless($this->canManage(), 403);
    }

    public function record(): void
    {
        abort_unless($this->canManage(), 403);

        $this->validate([
            'tenantId' => 'required|uuid',
            'amount' => 'required|numeric|min:0.01|max:999999999.99',
            'transactionReference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        app(CommissionCollectionService::class)->record(
            $this->tenantId,
            (float) $this->amount,
            $this->transactionReference !== '' ? $this->transactionReference : null,
            $this->notes !== '' ? $this->notes : null,
            auth()->id() ? (int) auth()->id() : null,
            null,
            'CASH',
        );

        // Tenant id + reference replay protection means a duplicate reference
        // returns the existing canonical record instead of creating revenue.

        $this->reset(['amount', 'transactionReference', 'notes']);
        session()->flash('message', 'Commission cash receipt recorded as PENDING verification.');
    }

    public function verify(string $id): void
    {
        abort_unless($this->canManage(), 403);

        app(CommissionCollectionService::class)->verify($id, (int) auth()->id());

        session()->flash('message', 'Commission cash receipt verified.');
    }

    public function reject(string $id): void
    {
        abort_unless($this->canManage(), 403);

        app(CommissionCollectionService::class)->reject($id, (int) auth()->id(), 'Rejected by platform finance.');

        session()->flash('message', 'Commission cash receipt rejected.');
    }

    public function reverse(string $id): void
    {
        abort_unless($this->canManage(), 403);

        app(CommissionCollectionService::class)->reverse($id, (int) auth()->id(), 'Reversed by platform finance from the collections console.');

        session()->flash('message', 'Verified commission cash receipt reversed.');
    }

    private function canManage(): bool
    {
        return PermissionMatrix::userCan(auth()->user(), 'commissions.manage');
    }

    public function render()
    {
        $tenants = Tenant::query()->orderBy('name')->limit(300)->get(['id', 'name']);

        $collections = CommissionCollection::query()
            ->with(['tenant', 'recordedBy', 'verifiedBy'])
            ->latest()
            ->take(100)
            ->get();

        $summary = app(PlatformRevenueService::class)->summary();

        return view('livewire.commission-collections', [
            'tenants' => $tenants,
            'collections' => $collections,
            'summary' => $summary,
        ]);
    }
}
