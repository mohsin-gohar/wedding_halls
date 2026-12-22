<?php

namespace App\Http\Controllers;

use App\Models\VendorRecruitmentApplication;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VendorRecruitmentDocumentController extends Controller
{
    public function __invoke(string $application, int $document): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user && $user->isSuperAdmin(), 403);

        $record = VendorRecruitmentApplication::query()->whereKey($application)->firstOrFail();
        $documents = (array) ($record->documents ?? []);
        $file = $documents[$document] ?? null;
        abort_unless(is_array($file) && isset($file['path']), 404);

        $path = ltrim((string) $file['path'], '/\\');
        $expectedPrefix = 'vendor-applications/'.$record->id.'/';
        abort_unless(str_starts_with($path, $expectedPrefix), 403);
        abort_unless(! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_contains($path, "\0"), 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $root = realpath($disk->path(''));
        $fullPath = realpath($disk->path($path));
        abort_unless(is_string($root) && is_string($fullPath), 404);

        $rootPrefix = rtrim(str_replace('\\', '/', $root), '/').'/';
        $normalizedFullPath = str_replace('\\', '/', $fullPath);
        abort_unless(str_starts_with($normalizedFullPath, $rootPrefix), 403);

        $expectedRoot = realpath($disk->path('vendor-applications/'.$record->id));
        abort_unless(is_string($expectedRoot), 404);
        $expectedRootPrefix = rtrim(str_replace('\\', '/', $expectedRoot), '/').'/';
        abort_unless(str_starts_with($normalizedFullPath, $expectedRootPrefix), 403);

        abort_unless(VendorRecruitmentApplication::documentHasVerifiedScan($file), 403);

        $downloadName = trim((string) ($file['original_name'] ?? 'document'));
        $downloadName = str_replace("\0", '', $downloadName);
        $downloadName = basename(str_replace('\\', '/', $downloadName));
        $downloadName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $downloadName) ?? 'document';
        $downloadName = trim($downloadName, " .\t\n\r\0\x0B");
        if ($downloadName === '' || $downloadName === '.' || $downloadName === '..') {
            $downloadName = 'document';
        }

        return $disk->download($path, $downloadName, ['X-Content-Type-Options' => 'nosniff']);
    }
}
