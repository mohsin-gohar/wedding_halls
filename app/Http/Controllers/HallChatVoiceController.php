<?php

namespace App\Http\Controllers;

use App\Models\HallChatMessage;
use App\Services\HallChatVoice;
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
        $mime = $disk->mimeType($record->voice_file);
        abort_unless(in_array($mime, ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/m4a', 'audio/webm'], true), 404);

        return new BinaryFileResponse($disk->path($record->voice_file), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ], false);
    }
}
