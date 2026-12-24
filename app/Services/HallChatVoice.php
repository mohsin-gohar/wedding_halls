<?php

namespace App\Services;

use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\User;
use App\Support\PermissionMatrix;
use App\Support\VoiceAudioFormat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class HallChatVoice
{
    public function create(Hall $hall, UploadedFile $file, array $attributes): ?HallChatMessage
    {
        $disk = Storage::disk('local');
        $directory = 'hall-chat-voice/'.$hall->id;
        $source = $file->getRealPath();
        $format = is_string($source) ? VoiceAudioFormat::inspect($source) : null;
        if ($format === null) {
            return null;
        }

        $filename = Str::random(40).'.'.$format['extension'];
        $path = $directory.'/'.$filename;
        // Livewire's TemporaryUploadedFile::storeAs can report the path even
        // if the underlying disk returned false. Verify the actual write.
        try {
            if ($disk->putFileAs($directory, $file, $filename) !== $path || ! $disk->exists($path)) {
                $disk->delete($path);

                return null;
            }
        } catch (Throwable) {
            try {
                $disk->delete($path);
            } catch (Throwable) {
                Log::warning('Could not remove an incomplete private voice write.');
            }

            return null;
        }

        try {
            return HallChatMessage::create(array_merge($attributes, [
                'hall_id' => $hall->id,
                'message_type' => 'voice',
                'voice_file' => $path,
            ]));
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    /** Remove staged voice bytes after an explicit send attempt or cancellation. */
    public static function discardTemporaryUpload(mixed $upload): void
    {
        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        try {
            $deleted = ! $upload->exists() || $upload->delete();
            // Livewire 4 stores a separate filename/MIME metadata sidecar.
            $metadata = FileUploadConfiguration::path($upload->getFilename().'.json', false);
            $temporaryDisk = FileUploadConfiguration::storage();
            $metadataDeleted = ! $temporaryDisk->exists($metadata) || $temporaryDisk->delete($metadata);
            if (! $deleted || ! $metadataDeleted) {
                Log::warning('Could not immediately remove a staged voice upload.');
            }
        } catch (Throwable) {
            // The configured private temporary disk also has expiry cleanup.
            // Never log the audio path, content or visitor identity.
            Log::warning('Could not immediately remove a staged voice upload.');
        }
    }

    public static function isPrivateMessage(HallChatMessage $message): bool
    {
        if ($message->message_type !== 'voice' || ! is_string($message->voice_file)) {
            return false;
        }

        $prefix = 'hall-chat-voice/'.$message->hall_id.'/';
        if (! str_starts_with($message->voice_file, $prefix)) {
            return false;
        }

        // Require a generated filename directly beneath this hall's directory.
        return preg_match('/^[A-Za-z0-9]+\.[a-z0-9]+$/D', substr($message->voice_file, strlen($prefix))) === 1;
    }

    public static function staffMay(Hall $hall, ?User $user, string $permission = 'messages.view'): bool
    {
        return $user !== null
            && $user->status === 'ACTIVE'
            && $user->isVendorStaff()
            && (string) $user->tenant_id === (string) $hall->tenant_id
            && PermissionMatrix::userCan($user, $permission);
    }

    public static function mayPlay(HallChatMessage $message, ?User $user, string $ip, string $session): bool
    {
        if ($user !== null && $user->status !== 'ACTIVE') {
            return false;
        }

        if ($message->hall && self::staffMay($message->hall, $user)) {
            return true;
        }

        // Visitor playback follows the same conversation identity as the chat.
        // A signed-in customer's own note additionally requires their account.
        return $session !== ''
            && $message->session_id === $session
            && $message->ip_address === $ip
            && ($message->sender_type !== 'customer' || $message->user_id === null
                || (string) $message->user_id === (string) $user?->id);
    }
}
