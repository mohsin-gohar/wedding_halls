<?php

namespace Tests\Feature;

use App\Livewire\HallMediaManager;
use App\Models\Hall;
use App\Models\User;
use App\Support\PublicContactNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicContactPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_account_number_is_not_inherited_by_hall_public_contact(): void
    {
        $this->seed();
        $hall = Hall::query()->firstOrFail();
        $hall->tenant->update(['phone' => '03001110001']);
        $hall->venue->update(['phone' => '03001110002']);
        $hall->tenant->users()->update(['phone' => '03001110003']);
        $hall->update(['website_settings' => []]);

        $this->assertNull($hall->fresh()->getWhatsappNumber());
        $this->assertNull($hall->fresh()->getWhatsappUrl());
    }

    public function test_hall_public_contact_can_be_published_and_cleared_without_affecting_shared_contacts(): void
    {
        $this->seed();
        $hall = Hall::query()->firstOrFail();
        $owner = User::query()->where('tenant_id', $hall->tenant_id)
            ->where('role', 'ROLE_TENANT_OWNER')->firstOrFail();

        $hall->tenant->update(['phone' => '03001110001']);
        $hall->venue->update(['phone' => '03001110002']);
        $owner->update(['phone' => '03001110003']);
        $hall->update(['website_settings' => ['phone' => '03001110004', 'whatsapp_number' => '03001110004']]);

        $other = $hall->replicate(['slug']);
        $other->name = 'Independent Contact Hall';
        $other->website_settings = ['phone' => '03001110005'];
        $other->save();

        Livewire::actingAs($owner)->test(HallMediaManager::class)
            ->call('switchHall', $hall->id)
            ->assertSet('phone', '03001110004')
            ->set('phone', '03001110006')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('03001110006', $hall->fresh()->getWhatsappNumber());
        $this->assertSame('923001110006', $hall->fresh()->getCleanWhatsappNumber());

        Livewire::actingAs($owner)->test(HallMediaManager::class)
            ->call('switchHall', $hall->id)
            ->set('phone', '')
            ->call('save')
            ->assertHasNoErrors();

        $cleared = $hall->fresh();
        $this->assertNull($cleared->getWhatsappNumber());
        $this->assertNull($cleared->getWhatsappUrl());
        $this->assertArrayNotHasKey('phone', $cleared->website_settings);
        $this->assertArrayNotHasKey('whatsapp_number', $cleared->website_settings);
        $this->assertSame('03001110005', $other->fresh()->getWhatsappNumber());
        $this->assertSame('03001110001', $hall->tenant->fresh()->phone);
        $this->assertSame('03001110002', $hall->venue->fresh()->phone);
        $this->assertSame('03001110003', $owner->fresh()->phone);
    }

    public function test_click_to_chat_normalizes_known_international_and_pakistani_numbers(): void
    {
        $this->assertSame('923001110006', PublicContactNumber::whatsappDigits('0300-1110006', 'PK'));
        $this->assertSame('923001110006', PublicContactNumber::whatsappDigits('+92 300 1110006', 'PK'));
        $this->assertSame('923001110006', PublicContactNumber::whatsappDigits('923001110006', 'PK'));
        $this->assertSame('447700900123', PublicContactNumber::whatsappDigits('0044 7700 900123', 'GB'));
        $this->assertSame('447700900123', PublicContactNumber::whatsappDigits('+44 7700 900123', 'PK'));
        $this->assertNull(PublicContactNumber::whatsappDigits('0300-1110006', 'GB'));
        $this->assertNull(PublicContactNumber::whatsappDigits('not a number', 'PK'));
        $this->assertNull(PublicContactNumber::whatsappDigits('+92 300 1110006 ext 5', 'PK'));
        $this->assertNull(PublicContactNumber::whatsappDigits('', 'PK'));
        $this->assertNull(PublicContactNumber::whatsappDigits('123', 'PK'));
    }
}
