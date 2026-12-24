<?php

namespace Tests\Feature;

use App\Livewire\HallChat;
use App\Livewire\HallMediaManager;
use App\Livewire\VenueChatWidget;
use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\Support\HallVoiceFixture;
use Tests\TestCase;

final class ProductionUploadPolicyProbeTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'File scanning is temporarily unavailable. This file was not accepted.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->app->instance('env', 'production');
        config(['services.clamav.enabled' => false, 'mail.default' => 'array', 'services.sms.driver' => 'log']);
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake(FileUploadConfiguration::disk());
    }

    public function test_hall_photo_rejected_without_permanent_file_and_message_visible(): void
    {
        $hall = Hall::query()->firstOrFail();
        $original = $hall->images;
        $owner = User::query()->where('tenant_id', $hall->tenant_id)->where('role', 'ROLE_TENANT_OWNER')->firstOrFail();
        Livewire::actingAs($owner)->test(HallMediaManager::class)
            ->set('imageUploads', [UploadedFile::fake()->image('photo.jpg', 32, 32)])
            ->call('uploadImages')->assertHasErrors(['imageUploads.0'])->assertSee(self::MESSAGE);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($original, $hall->fresh()->images);
    }

    public function test_voice_rejected_without_permanent_file_or_chat_row_and_message_visible(): void
    {
        $hall = Hall::query()->firstOrFail();
        $before = HallChatMessage::query()->count();
        $upload = HallVoiceFixture::upload();
        $c = Livewire::test(VenueChatWidget::class, ['hall' => $hall])->call('openChat')
            ->set('voiceRecording', $upload);
        $this->assertNotEmpty(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $c->call('uploadVoice')->assertHasErrors(['voiceRecording'])->assertSet('voiceRecording', null);
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($before, HallChatMessage::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('hall-chat-voice'));
        $c->assertSee(self::MESSAGE);
        $chat = Livewire::test(HallChat::class, ['slug' => $hall->slug])->set('voiceRecording', HallVoiceFixture::upload());
        $this->assertNotEmpty(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $chat->call('uploadVoice')->assertHasErrors(['voiceRecording'])->assertSet('voiceRecording', null)->assertSee(self::MESSAGE);
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $this->assertSame($before, HallChatMessage::query()->count());
    }
}
