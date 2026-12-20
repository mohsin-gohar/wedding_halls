<?php

namespace Tests\Feature;

use App\Livewire\HallChat;
use App\Livewire\VenueChatWidget;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicHallTrustTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_hall_without_moderated_reviews_shows_empty_state_not_testimonials(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $hall->update(['website_settings' => ['reviews' => [['quote' => 'Unverified marketing quote']]]]);

        $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('No guest reviews have been published for this venue yet.')
            ->assertDontSee('Unverified marketing quote')
            ->assertDontSee('Verified Host')
            ->assertDontSee('Chaudhry Bilal');
    }

    public function test_page_limits_reviews_to_approved_rows_for_this_hall_and_badges_only_a_matching_booking(): void
    {
        [$hall, $other] = Hall::publicVisible()->take(2)->get()->all();
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'customer_name' => 'Synthetic Guest',
            'customer_phone' => '+92 300 5550000',
            'customer_email' => $customer->email,
            'event_type' => 'Barat',
            'event_date' => today()->addDays(11)->toDateString(),
            'slot_type' => 'AFTERNOON',
            'guest_count' => 150,
            'grand_total' => 1000,
            'status' => 'CONFIRMED',
        ]);

        $this->review($hall, $customer, 'Real matched booking review.', ['booking_id' => $booking->id, 'is_verified_booking' => true]);
        $this->review($hall, User::factory()->create(), 'Approved but unverified review.', ['is_verified_booking' => true, 'booking_id' => $booking->id]);
        $this->review($hall, User::factory()->create(), 'Unpublished pending review.', ['status' => Review::STATUS_PENDING]);
        $this->review($other, $customer, 'Review for a different hall.');

        $page = $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Real matched booking review.')
            ->assertSee('Approved but unverified review.')
            ->assertDontSee('Unpublished pending review.')
            ->assertDontSee('Review for a different hall.');
        $this->assertSame(1, substr_count($page->getContent(), '>Verified booking<'));
        $this->assertStringNotContainsString($customer->email, $page->getContent());
    }

    public function test_unknown_amenities_ask_the_venue_instead_of_inventing_equipment(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $legacyDescription = 'Grand wedding banquet marquee ballroom featuring Austrian crystal chandeliers, climate control, VIP bridal suites, and standby CAT generators.';
        $hall->update([
            'description' => $legacyDescription,
            'has_air_conditioning' => false,
            'has_generator_backup' => false,
            'has_bridal_room' => false,
        ]);

        $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Ask the venue')
            ->assertDontSee('Austrian crystal chandeliers')
            ->assertDontSee('100% Cat Power');

        $question = 'Is there a generator or bridal room?';
        Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->call('askQuickQuestion', $question)
            ->assertHasNoErrors();
        Livewire::test(VenueChatWidget::class, ['hall' => $hall])
            ->set('humanOnlyMode', false)
            ->call('askQuickQuestion', $question)
            ->assertHasNoErrors();

        $messages = HallChatMessage::where('hall_id', $hall->id)->where('sender_type', 'bot')->pluck('message');
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $this->assertStringContainsString('Ask the venue', $message);
            $this->assertStringNotContainsString('Seamless Transfer', $message);
        }

        $this->assertSame($legacyDescription, $hall->fresh()->description);
        $hall->update([
            'description' => 'Owner-entered gallery details.',
            'has_generator_backup' => true,
        ]);
        $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Owner-entered gallery details.')
            ->assertSee('Generator backup listed')
            ->assertDontSee('100% Cat Power');
    }

    private function review(Hall $hall, User $user, string $body, array $attributes = []): void
    {
        Review::create(array_replace([
            'hall_id' => $hall->id,
            'user_id' => $user->id,
            'body' => $body,
            'rating' => 4,
            'status' => Review::STATUS_APPROVED,
        ], $attributes));
    }
}
