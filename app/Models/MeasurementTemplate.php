<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MeasurementTemplate extends Model
{
    protected $fillable = ['tenant_id', 'archived_at'];

    protected $casts = ['archived_at' => 'datetime'];

    public function versions(): HasMany
    {
        return $this->hasMany(MeasurementTemplateVersion::class);
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(MeasurementTemplateVersion::class)->latestOfMany('version');
    }
}
