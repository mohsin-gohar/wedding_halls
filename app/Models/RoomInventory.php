<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomInventory extends Model
{
    protected $fillable = [
        'property_name',
        'property_key',
        'room_number',
        'room_key',
        'room_type',
        'notes',
        'archived_at',
    ];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function stays(): HasMany
    {
        return $this->hasMany(RoomStay::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
