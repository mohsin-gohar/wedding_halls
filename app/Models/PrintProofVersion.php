<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintProofVersion extends Model
{
    use HasUuids;

    protected $fillable = [
        'id', 'operation_record_id', 'version', 'extension', 'original_name',
        'size_bytes', 'uploaded_by', 'approved_by', 'approved_at',
    ];

    protected $casts = ['approved_at' => 'datetime'];

    public function record(): BelongsTo
    {
        return $this->belongsTo(ServiceBookingOperationRecord::class, 'operation_record_id');
    }

    public function storagePath(): string
    {
        return "print-proofs/{$this->operation_record_id}/{$this->id}.{$this->extension}";
    }

    public function downloadName(): string
    {
        return "print-proof-v{$this->version}.{$this->extension}";
    }
}
