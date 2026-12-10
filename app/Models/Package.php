<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Package extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        // Keep the cached homepage package list in sync with edits.
        static::saved(fn () => Cache::forget('home.featured.v3'));
        static::deleted(fn () => Cache::forget('home.featured.v3'));
    }

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'per_head_price',
        'menu_items_json',
        'min_guests',
        'is_active',
    ];

    protected $casts = [
        'per_head_price' => 'decimal:2',
        'menu_items_json' => 'array',
        'min_guests' => 'integer',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Some seeded/legacy packages store menu_items_json as category => [dishes]
     * while newer ones store a flat list of dish names. Normalize both shapes
     * into a flat list of unique strings for forms and storefront cards.
     *
     * @return array<int, string>
     */
    public function flatMenuItems(): array
    {
        $items = $this->menu_items_json;

        if (! is_array($items)) {
            return [];
        }

        $flat = [];

        array_walk_recursive($items, function ($value) use (&$flat) {
            if (! is_string($value)) {
                return;
            }

            $value = trim($value);
            if ($value !== '') {
                $flat[] = $value;
            }
        });

        return array_values(array_unique($flat));
    }
}
