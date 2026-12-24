<?php

namespace Tests\Unit;

use App\Support\VoiceAudioFormat;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class VoiceAudioFormatTest extends TestCase
{
    public function test_browser_containers_require_audio_only_tracks_not_just_mime(): void
    {
        foreach ([
            'silent.m4a' => ['mime' => 'audio/mp4', 'extension' => 'm4a'],
            'silent.webm' => ['mime' => 'audio/webm', 'extension' => 'webm'],
            'mixed.mp4' => null,
            'mixed.webm' => null,
        ] as $name => $expected) {
            $contents = base64_decode(file_get_contents(__DIR__.'/../Fixtures/voice/'.$name.'.b64'), true);
            $file = UploadedFile::fake()->createWithContent($name, $contents);
            $this->assertSame($expected, VoiceAudioFormat::inspect($file->getRealPath()), $name);
        }
    }

    public function test_invalid_or_truncated_container_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('broken.webm', "\x1a\x45\xdf\xa3\xff");
        $this->assertNull(VoiceAudioFormat::inspect($file->getRealPath()));
    }
}
