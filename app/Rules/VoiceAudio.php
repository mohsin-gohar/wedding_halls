<?php

namespace App\Rules;

use App\Support\VoiceAudioFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class VoiceAudio implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $path = $value instanceof UploadedFile ? $value->getRealPath() : false;
        if (! is_string($path) || VoiceAudioFormat::inspect($path) === null) {
            $fail('Please send a valid audio-only MP3, WAV, Ogg, M4A or WebM recording.');
        }
    }
}
