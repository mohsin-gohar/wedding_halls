<?php

namespace App\Rules;

use App\Services\ClamAvScannerService;
use App\Services\PrivateClamAvHttpsScanner;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

class ClamAvClean implements ValidationRule
{
    public function __construct(private readonly bool $requireVerifiedScan = false) {}

    public static function verifiedScannerConfigured(): bool
    {
        $mode = config('services.clamav.mode');

        return (bool) config('services.clamav.enabled')
            && (in_array($mode, ['daemon', 'socket', 'binary'], true)
                || ($mode === 'https' && PrivateClamAvHttpsScanner::configured()));
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // In production, an unavailable scanner must never make uploads unchecked.
        $requireVerifiedScan = $this->requireVerifiedScan || app()->environment('production');

        if ($requireVerifiedScan && ! self::verifiedScannerConfigured()) {
            $fail($this->scannerUnavailableMessage());

            return;
        }

        if (! config('services.clamav.enabled') || (! $value instanceof UploadedFile && ! is_string($value))) {
            return;
        }

        $scanner = app(ClamAvScannerService::class);
        $result = $scanner->scan($value);

        if ($requireVerifiedScan && in_array($result['status'] ?? null, ['SCANNER_BYPASSED', 'SCANNER_DISABLED'], true)) {
            $fail($this->scannerUnavailableMessage());

            return;
        }

        if (! ($result['clean'] ?? false) || ($requireVerifiedScan && ($result['status'] ?? null) !== 'CLEAN')) {
            $fail($result['message'] ?? 'The :attribute failed malware security scanning.');
        }
    }

    private function scannerUnavailableMessage(): string
    {
        return $this->requireVerifiedScan
            ? 'Document scanning is unavailable. Submit your application without attachments.'
            : 'File scanning is temporarily unavailable. This file was not accepted.';
    }
}
