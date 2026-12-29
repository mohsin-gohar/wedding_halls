<?php

namespace Tests\Feature;

use App\Livewire\HallChat;
use App\Livewire\HallMediaManager;
use App\Livewire\VenueChatWidget;
use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\User;
use App\Services\HallChatVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\Support\HallVoiceFixture;
use Tests\TestCase;

// This proves the production application's behavior against a synthetic
// authenticated endpoint. It is not a live scanner or malware verdict test.
final class PrivateClamAvHttpsProductionProbeTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://scanner.example.test/scan';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->app->instance('env', 'production');
        config([
            'services.clamav.enabled' => true,
            'services.clamav.mode' => 'https',
            'services.clamav.https_url' => self::URL,
            'services.clamav.https_token' => 'synthetic-only-scanner-test-token-never-a-real-secret',
            'mail.default' => 'array',
            'services.sms.driver' => 'log',
        ]);
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake(FileUploadConfiguration::disk());
        $this->withSession(['synthetic_voice_test' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Http::preventStrayRequests();
    }

    private function mockCleanEndpoint(): void
    {
        Http::fake([
            self::URL => fn (Request $request) => Http::response([
                'status' => 'CLEAN',
                'sha256' => hash('sha256', $request->body()),
            ]),
        ]);
    }

    public function test_gallery_accepts_only_a_matching_endpoint_verdict_in_production(): void
    {
        $this->mockCleanEndpoint();
        $hall = Hall::query()->firstOrFail();
        $hall->tenant->subscriptionPlan?->update(['max_hall_media' => -1]);
        $owner = User::query()->where('tenant_id', $hall->tenant_id)->where('role', 'ROLE_TENANT_OWNER')->firstOrFail();

        Livewire::actingAs($owner)->test(HallMediaManager::class)
            ->set('imageUploads', [UploadedFile::fake()->image('synthetic-photo.jpg', 32, 32)])
            ->call('uploadImages')->assertHasNoErrors();

        $files = Storage::disk('public')->allFiles('halls/'.$hall->tenant_id.'/'.$hall->id.'/images');
        $this->assertCount(1, $files);
        $this->assertContains(Storage::disk('public')->url($files[0]), $hall->fresh()->images);
        Http::assertSentCount(1);
    }

    public function test_both_voice_surfaces_accept_matching_verdict_and_keep_audio_private(): void
    {
        $this->mockCleanEndpoint();
        $hall = Hall::publicVisible()->firstOrFail();
        $before = HallChatMessage::query()->max('id') ?? 0;

        Livewire::test(VenueChatWidget::class, ['hall' => $hall])->call('openChat')
            ->set('voiceRecording', HallVoiceFixture::upload())->call('uploadVoice')->assertHasNoErrors();
        Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->set('voiceRecording', HallVoiceFixture::upload())->call('uploadVoice')->assertHasNoErrors();

        $messages = HallChatMessage::query()->where('id', '>', $before)->where('message_type', 'voice')->get();
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $this->assertTrue(HallChatVoice::isPrivateMessage($message));
            Storage::disk('local')->assertExists($message->voice_file);
            Storage::disk('public')->assertMissing($message->voice_file);
        }
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        Http::assertSentCount(2);
    }

    public function test_wrong_digest_never_persists_media_and_both_voice_temps_are_cleaned_up(): void
    {
        Http::fake([
            self::URL => Http::response(['status' => 'CLEAN', 'sha256' => str_repeat('0', 64)]),
        ]);
        $hall = Hall::publicVisible()->firstOrFail();
        $before = HallChatMessage::query()->count();

        Livewire::test(VenueChatWidget::class, ['hall' => $hall])->call('openChat')
            ->set('voiceRecording', HallVoiceFixture::upload())
            ->call('uploadVoice')->assertHasErrors(['voiceRecording'])->assertSet('voiceRecording', null);
        Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->set('voiceRecording', HallVoiceFixture::upload())
            ->call('uploadVoice')->assertHasErrors(['voiceRecording'])->assertSet('voiceRecording', null);

        $this->assertSame($before, HallChatMessage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles('hall-chat-voice'));
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
    }
}
