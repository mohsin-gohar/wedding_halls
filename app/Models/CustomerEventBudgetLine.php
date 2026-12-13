<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerEventBudgetLine extends Model
{
    use HasUuids;

    protected $table = 'customer_event_budget_lines';

    protected $fillable = [
        'customer_event_id', 'category', 'name', 'planned_amount',
        'actual_amount', 'notes', 'sort',
    ];

    protected $casts = [
        'planned_amount' => 'decimal:2',
        'actual_amount' => 'decimal:2',
        'sort' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(CustomerEvent::class, 'customer_event_id');
    }

    public function variance(): float
    {
        return round((float) $this->planned_amount - (float) $this->actual_amount, 2);
    }
}
