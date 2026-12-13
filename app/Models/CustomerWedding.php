<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class CustomerWedding extends Model
{
    use HasUuids;

    protected $table = 'customer_weddings';

    protected $fillable = [
        'user_id', 'name', 'wedding_date', 'city', 'venue_text',
        'guest_count', 'total_budget', 'notes', 'status',
    ];

    protected $casts = [
        'wedding_date' => 'date',
        'guest_count' => 'integer',
        'total_budget' => 'decimal:2',
    ];

    public const STATUSES = ['PLANNING', 'BOOKED', 'COMPLETED', 'CANCELLED'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** Functions / ceremonies under this wedding. */
    public function events(): HasMany
    {
        return $this->hasMany(CustomerEvent::class, 'customer_wedding_id');
    }

    /** @return Collection<int, CustomerEvent> */
    public function functions(): Collection
    {
        return $this->events()->orderBy('event_date')->get();
    }

    public function progress(): array
    {
        $events = $this->events()->with('tasks', 'budgetLines')->get();

        $tasksTotal = 0;
        $tasksDone = 0;
        $functionsTotal = $events->count();
        $functionsDone = 0;
        $planned = 0.0;
        $actual = 0.0;
        $estimatedBudget = 0.0;

        foreach ($events as $event) {
            $eventTasks = $event->tasks;
            $eventTasksTotal = $eventTasks->count();
            $eventTasksDone = $eventTasks->where('status', 'DONE')->count();

            $tasksTotal += $eventTasksTotal;
            $tasksDone += $eventTasksDone;
            $estimatedBudget += (float) ($event->estimated_budget ?? 0);

            if ($event->status === 'COMPLETED' || ($eventTasksTotal > 0 && $eventTasksDone === $eventTasksTotal)) {
                $functionsDone++;
            }

            $planned += (float) $event->budgetLines->sum('planned_amount');
            $actual += (float) $event->budgetLines->sum('actual_amount');
        }

        return [
            'functions_total' => $functionsTotal,
            'functions_done' => $functionsDone,
            'tasks_total' => $tasksTotal,
            'tasks_done' => $tasksDone,
            'tasks_percent' => $tasksTotal > 0 ? (int) round($tasksDone / $tasksTotal * 100) : 0,
            'functions_percent' => $functionsTotal > 0 ? (int) round($functionsDone / $functionsTotal * 100) : 0,
            'planned_total' => round($planned, 2),
            'actual_total' => round($actual, 2),
            'estimated_total' => round($estimatedBudget, 2),
            'variance' => round($planned - $actual, 2),
            'wedding_budget' => (float) ($this->total_budget ?? 0),
        ];
    }
}
