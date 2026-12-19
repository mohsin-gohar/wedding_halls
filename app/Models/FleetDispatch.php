<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetDispatch extends Model
{
    protected $fillable = [
        'tenant_id', 'service_booking_id', 'car_fleet_id', 'fleet_driver_id',
        'booking_reference', 'vehicle_label', 'driver_name', 'starts_at', 'ends_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return ['cancelled_at' => 'immutable_datetime'];
    }

    public function serviceBooking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class);
    }
}
