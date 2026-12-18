<?php

namespace App\Rules;

use App\Services\ClamAvScannerService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

class ClamAvClean implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('services.clamav.enabled') || (! $value instanceof UploadedFile && ! is_string($value))) {
            return;
        }

        $scanner = app(ClamAvScannerService::class);
        $result = $scanner->scan($value);

        if (! ($result['clean'] ?? false)) {
            $fail($result['message'] ?? 'The :attribute failed malware security scanning.');
        }
    }
}
