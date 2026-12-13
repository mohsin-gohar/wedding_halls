<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Repository-side custom-domain provisioning. Real DNS/TLS still require an
 * owner-controlled registrar + server; verification is explicit, never assumed.
 */
class CustomDomainService
{
    public function requestDomain(Tenant $tenant, string $domain, ?int $actorUserId = null): void
    {
        $domain = $this->normalizeDomain($domain);

        if (! $tenant->planAllows('custom_domain')) {
            throw new \InvalidArgumentException('Your subscription plan does not include custom domains.');
        }

        if ($domain === '') {
            throw new \InvalidArgumentException('A valid public domain name is required.');
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($appHost && mb_strtolower($appHost) === $domain) {
            throw new \InvalidArgumentException('The platform domain cannot be claimed as a vendor custom domain.');
        }

        DB::transaction(function () use ($tenant, $domain, $actorUserId): void {
            $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            if (Tenant::query()->where('custom_domain', $domain)->whereKeyNot($locked->id)->exists()) {
                throw new \InvalidArgumentException('This custom domain is already reserved.');
            }

            $previous = $locked->custom_domain;
            $locked->update(['custom_domain' => $domain, 'custom_domain_verified_at' => null]);

            AuditLog::log(
                'CUSTOM_DOMAIN_REQUESTED',
                "Custom domain [{$domain}] requested; DNS/TLS verification pending. Previous domain: ".($previous ?? 'none').'. Actor: '.($actorUserId ?? 'system').'.',
                (string) $locked->id,
                'Tenant',
                (string) $locked->id
            );
        });
    }

    /** Mark verified only after an external DNS/TLS check has actually passed. */
    public function markVerified(string $tenantId, bool $externalDnsTlsVerified, ?int $adminUserId = null): void
    {
        if (! $externalDnsTlsVerified) {
            throw new \InvalidArgumentException('Real external DNS + TLS verification is required.');
        }

        DB::transaction(function () use ($tenantId, $adminUserId): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            abort_unless($tenant->custom_domain, 422, 'No custom domain has been requested.');

            $tenant->update(['custom_domain_verified_at' => now()]);
            AuditLog::log('CUSTOM_DOMAIN_VERIFIED', "Custom domain [{$tenant->custom_domain}] externally verified. Admin: ".($adminUserId ?? 'system').'.', (string) $tenant->id, 'Tenant', (string) $tenant->id);
        });
    }

    public function revoke(string $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $old = $tenant->custom_domain;
            $tenant->update(['custom_domain' => null, 'custom_domain_verified_at' => null]);
            AuditLog::log('CUSTOM_DOMAIN_REVOKED', 'Custom domain revoked. Previous domain: '.($old ?? 'none'), (string) $tenant->id, 'Tenant', (string) $tenant->id);
        });
    }

    public function forDomain(string $domain): ?Tenant
    {
        $domain = $this->normalizeDomain($domain);
        if ($domain === '') {
            return null;
        }

        return Tenant::query()
            ->where('custom_domain', $domain)
            ->whereNotNull('custom_domain_verified_at')
            ->first();
    }

    private function normalizeDomain(string $domain): string
    {
        $domain = mb_strtolower(trim($domain));
        $domain = preg_replace('~^https?://~', '', $domain) ?? '';
        $domain = preg_replace('~[/:?#].*$~', '', $domain) ?? '';
        $domain = rtrim($domain, '.');

        if ($domain === '' || Str::contains($domain, ['..', '_', '@', ' ']) || filter_var($domain, FILTER_VALIDATE_IP)) {
            return '';
        }

        if (str_starts_with($domain, 'www.')) {
            $domain = substr($domain, 4);
        }

        return preg_match('/^(?!-)(?:[a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $domain) ? $domain : '';
    }
}
