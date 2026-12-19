<?php

namespace App\Http\Controllers;

use App\Models\PrintProofVersion;
use App\Services\PrintProofService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrintProofDownloadController extends Controller
{
    public function __invoke(Request $request, PrintProofService $proofs, string $version): StreamedResponse
    {
        $allowedRecords = $proofs->recordQuery($request->user())->select('service_booking_operation_records.id');
        $proof = PrintProofVersion::query()->whereIn('operation_record_id', $allowedRecords)->findOrFail($version);
        abort_unless(in_array($proof->extension, ['pdf', 'png', 'jpg'], true), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($proof->storagePath()), 404);

        return $disk->download($proof->storagePath(), $proof->downloadName(), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
