<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MeasurementTemplateVersion extends Model
{
    protected $fillable = ['version', 'name', 'unit', 'fields', 'created_by'];

    protected $casts = ['fields' => 'array'];
}
