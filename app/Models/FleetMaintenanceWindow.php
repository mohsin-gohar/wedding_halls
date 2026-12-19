<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetMaintenanceWindow extends Model
{
    protected $fillable = [
        'tenant_id', 'car_fleet_id', 'vehicle_label', 'reason', 'starts_at', 'ends_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return ['cancelled_at' => 'immutable_datetime'];
    }
}
