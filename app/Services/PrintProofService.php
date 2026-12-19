<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PrintProofVersion;
use App\Models\ServiceBookingOperationRecord;
use App\Models\User;
use App\Rules\ClamAvClean;
use App\Support\PermissionMatrix;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PrintProofService
{
    private const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    public function recordQuery(User $actor, bool $write = false): Builder
    {
        abort_unless(self::canAccess($actor, $write), 403);

        return ServiceBookingOperationRecord::query()
            ->where('tenant_id', $actor->tenant_id)
            ->where('category_slug', 'invitations-printing')
            ->where('record_type', 'print_proof')
            ->whereHas('booking', fn (Builder $query) => $query->where('tenant_id', $actor->tenant_id));
    }

    public static function canAccess(User $actor, bool $write = false): bool
    {
        return $actor->status === 'ACTIVE'
            && ! $actor->isCustomer()
            && ! $actor->isBranchScoped()
            && $actor->tenant?->is_active
            && $actor->tenant?->vendorCategory?->slug === 'invitations-printing'
            && ! TenantAccess::isLocked($actor->tenant)
            && PermissionMatrix::userCan($actor, 'service-bookings.view')
            && (! $write || PermissionMatrix::userCan($actor, 'service-bookings.update'));
    }

    public function upload(User $actor, string $bookingId, int $recordId, UploadedFile $file): PrintProofVersion
    {
        $record = $this->recordQuery($actor, true)
            ->where('service_booking_id', $bookingId)
            ->findOrFail($recordId);
        $this->assertOpen($record);

        Validator::validate(['proofFile' => $file], [
            'proofFile' => ['bail', 'required', 'file', 'max:10240'],
        ]);
        $localPath = $file->getRealPath();
        $mime = is_string($localPath) && is_readable($localPath)
            ? (new \finfo(FILEINFO_MIME_TYPE))->file($localPath)
            : null;
        if (! $mime || ! isset(self::MIME_EXTENSIONS[$mime])) {
            throw ValidationException::withMessages(['proofFile' => 'Select a valid PDF, PNG, or JPEG file.']);
        }

        if (app()->environment('production') && (
            ! config('services.clamav.enabled') || ! config('services.clamav.fail_closed')
            || config('services.clamav.mode') === 'mock'
        )) {
            throw ValidationException::withMessages(['proofFile' => 'Private proof uploads are unavailable until secure scanning is configured.']);
        }

        Validator::validate(['proofFile' => $file], ['proofFile' => [new ClamAvClean]]);

        $version = new PrintProofVersion([
            'id' => (string) Str::uuid(),
            'operation_record_id' => $record->getKey(),
            'extension' => self::MIME_EXTENSIONS[$mime],
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $file->getClientOriginalName()) ?: 'Proof', 240, ''),
            'size_bytes' => $file->getSize(),
            'uploaded_by' => $actor->getKey(),
        ]);

        $path = $version->storagePath();
        $disk = Storage::disk('local');

        try {
            if (! $disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private'])) {
                throw ValidationException::withMessages(['proofFile' => 'The proof could not be saved. Try again.']);
            }

            return DB::transaction(function () use ($record, $actor, $version): PrintProofVersion {
                $locked = $this->recordQuery($actor, true)->lockForUpdate()->findOrFail($record->getKey());
                $this->assertOpen($locked);
                $version->version = (int) $locked->printProofVersions()->max('version') + 1;
                $version->save();

                $this->audit($actor, $version, 'PRINT_PROOF_UPLOADED');

                return $version;
            });
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
    }

    public function approve(User $actor, string $bookingId, int $recordId, string $versionId): void
    {
        DB::transaction(function () use ($actor, $bookingId, $recordId, $versionId): void {
            $record = $this->recordQuery($actor, true)
                ->where('service_booking_id', $bookingId)
                ->lockForUpdate()
                ->findOrFail($recordId);
            $this->assertOpen($record);

            $version = $record->printProofVersions()->findOrFail($versionId);
            if ($version->approved_at !== null) {
                return;
            }
            if ($version->getKey() !== $record->printProofVersions()->orderByDesc('version')->value('id')) {
                throw ValidationException::withMessages(['proofFile' => 'Only the newest proof version can be approved.']);
            }

            $version->update(['approved_by' => $actor->getKey(), 'approved_at' => now()]);
            $this->audit($actor, $version, 'PRINT_PROOF_APPROVED');
        });
    }

    private function assertOpen(ServiceBookingOperationRecord $record): void
    {
        if ($record->status === 'cancelled' || in_array($record->booking->status, ['CANCELLED', 'DECLINED'], true)) {
            throw ValidationException::withMessages(['proofFile' => 'Proofs for cancelled or declined work cannot be changed.']);
        }
    }

    private function audit(User $actor, PrintProofVersion $version, string $action): void
    {
        AuditLog::log($action, "Print proof v{$version->version} · record {$version->operation_record_id}", $actor->tenant_id, 'PrintProofVersion', $version->getKey());
    }
}
