<?php

namespace App\Http\Controllers;

use App\Models\HallChatMessage;
use App\Services\HallChatVoice;
use App\Support\VoiceAudioFormat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HallChatVoiceController extends Controller
{
    public function __invoke(Request $request, string $message): BinaryFileResponse
    {
        $record = HallChatMessage::query()->with('hall')->findOrFail($message);

        abort_unless(HallChatVoice::isPrivateMessage($record)
            && HallChatVoice::mayPlay($record, $request->user(), $request->ip() ?? '', $request->session()->getId()), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->voice_file), 404);
        $format = VoiceAudioFormat::inspect($disk->path($record->voice_file));
        abort_unless($format !== null, 404);

        return new BinaryFileResponse($disk->path($record->voice_file), 200, [
            'Content-Type' => $format['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ], false);
    }
}
