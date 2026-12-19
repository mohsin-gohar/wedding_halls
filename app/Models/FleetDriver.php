<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetDriver extends Model
{
    protected $fillable = ['tenant_id', 'name', 'phone', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }
}
