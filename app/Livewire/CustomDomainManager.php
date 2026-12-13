<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Services\CustomDomainService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app', ['title' => 'Custom Domain'])]
class CustomDomainManager extends Component
{
    public string $domain = '';

    public ?string $feedback = null;

    public ?string $error = null;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user && $user->tenant_id && $user->isTenantOwner(), 403);
        $this->domain = (string) (Tenant::query()->whereKey($user->tenant_id)->value('custom_domain') ?? '');
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user && $user->tenant_id && $user->isTenantOwner(), 403);

        return Tenant::query()->whereKey($user->tenant_id)->with('subscriptionPlan')->firstOrFail();
    }

    public function requestDomain(): void
    {
        $this->validate(['domain' => ['required', 'string', 'max:255']]);
        try {
            app(CustomDomainService::class)->requestDomain($this->tenant(), $this->domain, auth()->id() ? (int) auth()->id() : null);
            $this->feedback = 'Domain requested. Real DNS + TLS verification and server configuration are still required.';
            $this->error = null;
        } catch (\InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();
            $this->feedback = null;
        }
    }

    public function revokeDomain(): void
    {
        app(CustomDomainService::class)->revoke($this->tenant()->id);
        $this->domain = '';
        $this->feedback = 'Custom domain revoked.';
        $this->error = null;
    }

    public function render()
    {
        $tenant = $this->tenant();

        return view('livewire.custom-domain-manager', [
            'tenant' => $tenant,
            'hasCustomDomain' => $tenant->planAllows('custom_domain'),
        ]);
    }
}
