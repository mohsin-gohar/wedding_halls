<?php

namespace Tests\Feature;

use App\Livewire\HallChat;
use App\Livewire\VenueChatWidget;
use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HallChatVoice;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\Support\HallVoiceFixture;
use Tests\TestCase;

class PrivateHallVoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake(FileUploadConfiguration::disk());
        // This is access/storage testing, not a scanner-success receipt.
        config(['services.clamav.enabled' => false]);
        $this->withSession(['synthetic_voice_test' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function hall(): Hall
    {
        return Hall::publicVisible()->firstOrFail();
    }

    private function voice(?array $overrides = null): HallChatMessage
    {
        return app(HallChatVoice::class)->create($this->hall(), HallVoiceFixture::upload(), array_merge([
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'session_id' => session()->getId(),
            'sender_type' => 'customer',
            'message' => 'Synthetic silent voice message',
            'is_read' => false,
        ], $overrides ?? []));
    }

    public function test_both_upload_surfaces_write_only_private_files_and_render_scoped_links(): void
    {
        $hall = $this->hall();
        $widget = Livewire::test(VenueChatWidget::class, ['hall' => $hall])->call('openChat')
            ->set('voiceRecording', HallVoiceFixture::upload())->call('uploadVoice')->assertHasNoErrors();
        $first = HallChatMessage::query()->where('message_type', 'voice')->firstOrFail();
        $widget->assertSee(route('hall-chat.voice', ['message' => $first->id]), false)
            ->assertDontSee($first->voice_file);

        $chat = Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->set('voiceRecording', HallVoiceFixture::upload())->assertSee('Send voice')->call('uploadVoice')->assertHasNoErrors();
        $second = HallChatMessage::query()->where('message_type', 'voice')->where('id', '!=', $first->id)->firstOrFail();
        $chat->assertSee(route('hall-chat.voice', ['message' => $second->id]), false)
            ->assertDontSee($second->voice_file);

        foreach ([$first, $second] as $msg) {
            $this->assertTrue(HallChatVoice::isPrivateMessage($msg));
            Storage::disk('local')->assertExists($msg->voice_file);
            Storage::disk('public')->assertMissing($msg->voice_file);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
    }

    public function test_cancel_removes_staged_voice_and_metadata_without_a_message(): void
    {
        $before = HallChatMessage::query()->count();
        $chat = Livewire::test(HallChat::class, ['slug' => $this->hall()->slug])
            ->set('voiceRecording', HallVoiceFixture::upload());
        $this->assertNotEmpty(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $chat->call('cancelVoiceRecording')->assertSet('voiceRecording', null)->assertHasNoErrors();
        $this->assertSame([], FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::directory()));
        $this->assertSame([], Storage::disk('local')->allFiles('hall-chat-voice'));
        $this->assertSame($before, HallChatMessage::query()->count());
    }

    public function test_failed_private_write_does_not_record_a_voice_message(): void
    {
        $hall = $this->hall();
        $before = HallChatMessage::query()->count();
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);

        $this->assertNull(app(HallChatVoice::class)->create($hall, HallVoiceFixture::upload(), []));
        $this->assertSame($before, HallChatMessage::query()->count());
    }

    public function test_originating_guest_can_play_and_unrelated_guest_cannot(): void
    {
        $voice = $this->voice();
        $url = route('hall-chat.voice', ['message' => $voice->id]);
        $res = $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk('local')->get($voice->voice_file), $res->baseResponse->getFile()->getContent());
        $this->withHeader('Range', 'bytes=0-15')->get($url)->assertStatus(206)
            ->assertHeader('Content-Length', '16');
        $this->flushHeaders();

        $other = $this->voice(['session_id' => str_repeat('x', 40)]);
        $this->get(route('hall-chat.voice', ['message' => $other->id]))->assertNotFound();
    }

    public function test_tenant_staff_permissions_and_no_platform_or_cross_tenant_bypass(): void
    {
        $hall = $this->hall();
        $voice = $this->voice(['session_id' => str_repeat('x', 40)]);
        $url = route('hall-chat.voice', ['message' => $voice->id]);
        $owner = User::factory()->create(['tenant_id' => $hall->tenant_id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $this->actingAs($owner)->get($url)->assertOk();

        $sameTenantUnprivileged = User::factory()->create(['tenant_id' => $hall->tenant_id, 'role' => 'ROLE_INVENTORY_MANAGER', 'status' => 'ACTIVE']);
        $this->actingAs($sameTenantUnprivileged)->get($url)->assertNotFound();
        $otherTenant = Tenant::query()->where('id', '!=', $hall->tenant_id)->firstOrFail();
        $otherOwner = User::factory()->create(['tenant_id' => $otherTenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $this->actingAs($otherOwner)->get($url)->assertNotFound();
        $platform = User::factory()->create(['role' => 'ROLE_SUPER_ADMIN', 'tenant_id' => null, 'status' => 'ACTIVE', 'two_factor_enabled' => false]);
        $this->actingAs($platform)->get($url)->assertNotFound();
    }

    public function test_legacy_public_audio_is_not_exposed_by_new_player_or_controller(): void
    {
        $hall = $this->hall();
        $legacy = HallChatMessage::create([
            'hall_id' => $hall->id, 'ip_address' => '127.0.0.1', 'session_id' => session()->getId(),
            'sender_type' => 'customer', 'message_type' => 'voice', 'message' => 'Synthetic previous voice note',
            'voice_file' => 'hall-voice-messages/'.$hall->id.'/legacy.mp3',
        ]);
        Storage::disk('public')->put($legacy->voice_file, 'synthetic placeholder');
        $this->get(route('hall-chat.voice', ['message' => $legacy->id]))->assertNotFound();
        Livewire::test(VenueChatWidget::class, ['hall' => $hall])->call('openChat')
            ->assertSee('Voice note unavailable.')->assertDontSee($legacy->voice_file);
        // Legacy migration or removal needs a separate, authorized inventory.
        Storage::disk('public')->assertExists($legacy->voice_file);
    }
}
