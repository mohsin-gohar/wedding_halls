<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorFavorite extends Model
{
    protected $table = 'vendor_favorites';

    protected $fillable = ['customer_id', 'tenant_id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Toggle ownership-safe: never trusts a tenant id from another customer context. */
    public static function toggle(int $customerId, string $tenantId): bool
    {
        $existing = static::query()
            ->where('customer_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->first();

        if ($existing) {
            $existing->delete();

            return false;
        }

        if (! Tenant::query()->whereKey($tenantId)->exists()) {
            throw new \InvalidArgumentException('The selected vendor does not exist.');
        }

        static::firstOrCreate(['customer_id' => $customerId, 'tenant_id' => $tenantId]);

        return true;
    }

    public static function isFavorite(int $customerId, string $tenantId): bool
    {
        return static::query()
            ->where('customer_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->exists();
    }
}
