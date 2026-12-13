<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\CustomDomainService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app', ['title' => 'Custom Domain Administration'])]
class CustomDomainAdmin extends Component
{
    public array $externalProof = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    public function verify(string $tenantId): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
        $proof = (bool) ($this->externalProof[$tenantId] ?? false);
        app(CustomDomainService::class)->markVerified($tenantId, $proof, auth()->id() ? (int) auth()->id() : null);
    }

    public function revoke(string $tenantId): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
        app(CustomDomainService::class)->revoke($tenantId);
    }

    public function render()
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        return view('livewire.custom-domain-admin', [
            'tenants' => Tenant::query()->whereNotNull('custom_domain')->with('subscriptionPlan')->orderBy('name')->get(),
            'recentAudit' => AuditLog::query()->where('action', 'like', 'CUSTOM_DOMAIN_%')->latest()->take(50)->get(),
        ]);
    }
}
