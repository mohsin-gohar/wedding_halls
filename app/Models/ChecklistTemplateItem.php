<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistTemplateItem extends Model
{
    use HasUuids;

    protected $table = 'checklist_template_items';

    protected $fillable = ['checklist_template_id', 'title', 'due_offset_days', 'sort'];

    protected $casts = [
        'due_offset_days' => 'integer',
        'sort' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id');
    }
}
