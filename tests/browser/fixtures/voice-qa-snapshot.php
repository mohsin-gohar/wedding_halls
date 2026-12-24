<?php

use App\Models\HallChatMessage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getConfig();
$sqlitePath = ($database['driver'] ?? null) === 'sqlite' ? realpath($database['database']) : false;
$localSqlite = is_string($sqlitePath)
    && str_starts_with($sqlitePath, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR)
    && preg_match('/[-_]browser\.sqlite$/D', $sqlitePath) === 1;
$localMysql = ($database['driver'] ?? null) === 'mysql'
    && in_array($database['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
    && ($database['database'] ?? null) === 'riwaj_grand_browser';

if (! $app->environment('local', 'testing') || ! ($localMysql || $localSqlite)
    || FileUploadConfiguration::disk() !== 'local'
    || config('services.clamav.enabled')) {
    fwrite(STDERR, "Voice browser QA requires the isolated local browser database, private temp disk and local scanner-disabled fixture.\n");
    exit(1);
}

echo json_encode([
    'voiceRows' => HallChatMessage::query()->where('message_type', 'voice')->count(),
    'temporaryFiles' => count(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory())),
    'privateVoiceFiles' => count(Storage::disk('local')->allFiles('hall-chat-voice')),
    'publicVoiceFiles' => count(Storage::disk('public')->allFiles('hall-voice-messages')),
], JSON_THROW_ON_ERROR);
