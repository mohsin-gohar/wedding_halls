<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerEventComparison extends Model
{
    use HasUuids;

    protected $table = 'customer_event_comparisons';

    protected $fillable = ['customer_event_id', 'name', 'tenant_ids'];

    protected $casts = ['tenant_ids' => 'array'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(CustomerEvent::class, 'customer_event_id');
    }
}
