<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerEvent extends Model
{
    use HasUuids;

    protected $table = 'customer_events';

    protected $fillable = [
        'user_id', 'customer_wedding_id', 'name', 'event_type', 'event_date', 'city', 'venue_text',
        'guest_count', 'estimated_budget', 'notes', 'status',
    ];

    protected $casts = [
        'event_date' => 'date',
        'guest_count' => 'integer',
        'estimated_budget' => 'decimal:2',
    ];

    public const EVENT_TYPES = ['MEHNDI', 'BARAAT', 'WALIMA', 'ENGAGEMENT', 'BIRTHDAY', 'CORPORATE', 'WEDDING', 'NIKKAH', 'OTHER'];

    public const STATUSES = ['PLANNING', 'BOOKED', 'COMPLETED', 'CANCELLED'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** Parent wedding when this event is one function/ceremony. */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(CustomerWedding::class, 'customer_wedding_id');
    }

    public function vendors(): HasMany
    {
        return $this->hasMany(CustomerEventVendor::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(CustomerEventTask::class)->orderBy('sort');
    }

    public function budgetLines(): HasMany
    {
        return $this->hasMany(CustomerEventBudgetLine::class)->orderBy('sort');
    }

    public function savedComparisons(): HasMany
    {
        return $this->hasMany(CustomerEventComparison::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function progress(): array
    {
        $tasksTotal = $this->tasks()->count();
        $tasksDone = $this->tasks()->where('status', 'DONE')->count();
        $planned = (float) $this->budgetLines()->sum('planned_amount');
        $actual = (float) $this->budgetLines()->sum('actual_amount');

        return [
            'tasks_total' => $tasksTotal,
            'tasks_done' => $tasksDone,
            'tasks_percent' => $tasksTotal > 0 ? (int) round($tasksDone / $tasksTotal * 100) : 0,
            'planned_total' => round($planned, 2),
            'actual_total' => round($actual, 2),
            'variance' => round($planned - $actual, 2),
            'estimated_budget' => (float) ($this->estimated_budget ?? 0),
        ];
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /** Total verified spend across bookings linked to this event. */
    public function paidTotal(): float
    {
        return (float) $this->bookings()->sum('paid_amount');
    }
}
