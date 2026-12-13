<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadAttribution extends Model
{
    use HasUuids;

    protected $fillable = [
        'lead_type', 'lead_id', 'user_id', 'tenant_id', 'source',
        'referral_code', 'utm_source', 'utm_medium', 'utm_campaign',
        'utm_term', 'utm_content', 'landing_page', 'referrer',
        'first_touch', 'last_touch', 'first_touched_at', 'last_touched_at', 'converted_at',
    ];

    protected $casts = [
        'first_touch' => 'array',
        'last_touch' => 'array',
        'first_touched_at' => 'datetime',
        'last_touched_at' => 'datetime',
        'converted_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
