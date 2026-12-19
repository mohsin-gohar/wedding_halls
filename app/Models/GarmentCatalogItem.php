<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GarmentCatalogItem extends Model
{
    protected $fillable = ['tenant_id', 'code', 'name', 'notes', 'archived_at'];

    protected $casts = ['archived_at' => 'datetime'];
}
