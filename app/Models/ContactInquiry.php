<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ContactInquiry extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'city',
        'event_date',
        'message',
        'status',
    ];

    public const STATUSES = ['NEW', 'CONTACTED', 'RESOLVED', 'SPAM'];

    protected $casts = [
        'event_date' => 'date',
    ];

    public function followupTask(): HasOne
    {
        return $this->hasOne(PlatformTask::class);
    }
}
