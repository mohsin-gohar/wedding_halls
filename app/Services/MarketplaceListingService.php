<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketplaceListingService
{
    public function ownerListing(User $actor): Tenant
    {
        return Tenant::query()->findOrFail($this->ownerTenantId($actor));
    }

    public function requestPublication(User $actor): void
    {
        $tenantId = $this->ownerTenantId($actor);

        DB::transaction(function () use ($actor, $tenantId): void {
            $tenant = $this->lockTenant($tenantId);
            if ($tenant->marketplace_visible || $tenant->marketplace_consent_id) {
                return;
            }

            $tenant->forceFill([
                'marketplace_consent_id' => (string) Str::uuid(),
                'marketplace_consent_at' => now(),
            ])->save();

            $this->record($actor, $tenant, 'MARKETPLACE_CONSENT_GRANTED', 'Owner requested directory publication.');
        }, 3);
    }

    public function withdrawPublication(User $actor): void
    {
        $this->hide($actor, $this->ownerTenantId($actor), 'MARKETPLACE_CONSENT_WITHDRAWN', 'Owner withdrew directory listing consent.');
    }

    public function publish(User $actor, string $tenantId, string $consentId): void
    {
        $this->assertReviewer($actor);

        DB::transaction(function () use ($actor, $tenantId, $consentId): void {
            $tenant = $this->lockTenant($tenantId);
            if (! $tenant->marketplace_consent_id || $tenant->marketplace_consent_id !== $consentId) {
                throw ValidationException::withMessages(['listing' => 'Valid owner consent is required. Refresh the vendor row and review the current request.']);
            }

            if (! $tenant->canAcceptBookings() || ! Tenant::query()->whereKey($tenantId)->publicVisible()->exists()) {
                throw ValidationException::withMessages(['listing' => 'Only active, verified vendors with current access can be published.']);
            }

            if (! $tenant->marketplace_visible) {
                $tenant->forceFill(['marketplace_visible' => true])->save();
                $this->record($actor, $tenant, 'MARKETPLACE_LISTING_PUBLISHED', 'Administrator published the requested directory listing.');
            }
        }, 3);
        Cache::forget('home.featured.v3');
    }

    public function unpublish(User $actor, string $tenantId): void
    {
        $this->assertReviewer($actor);
        $this->hide($actor, $tenantId, 'MARKETPLACE_LISTING_REMOVED', 'Administrator removed or declined the directory listing; a new owner request is required.');
    }

    private function hide(User $actor, string $tenantId, string $action, string $description): void
    {
        DB::transaction(function () use ($actor, $tenantId, $action, $description): void {
            $tenant = $this->lockTenant($tenantId);
            if (! $tenant->marketplace_visible && ! $tenant->marketplace_consent_id) {
                return;
            }

            $tenant->forceFill([
                'marketplace_visible' => false,
                'marketplace_consent_id' => null,
                'marketplace_consent_at' => null,
            ])->save();

            $this->record($actor, $tenant, $action, $description);
        }, 3);
        Cache::forget('home.featured.v3');
    }

    private function lockTenant(string $tenantId): Tenant
    {
        return Tenant::query()->lockForUpdate()->findOrFail($tenantId);
    }

    private function ownerTenantId(User $actor): string
    {
        abort_unless($actor->status === 'ACTIVE' && $actor->isTenantOwner() && $actor->tenant_id, 403);

        return $actor->tenant_id;
    }

    private function assertReviewer(User $actor): void
    {
        abort_unless($actor->status === 'ACTIVE' && $actor->isSuperAdmin(), 403);
    }

    private function record(User $actor, Tenant $tenant, string $action, string $description): void
    {
        AuditLog::create([
            'tenant_id' => $tenant->id,
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => 'Tenant',
            'entity_id' => $tenant->id,
            'description' => $description,
            'ip_address' => request()->ip(),
        ]);
    }
}
