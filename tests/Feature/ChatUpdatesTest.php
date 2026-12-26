<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\SpecialOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesTransitData;
use Tests\TestCase;

class ChatUpdatesTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_refresh_gets_only_the_messages_after_the_last_one_on_the_phone(): void
    {
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $this->createDriver());
        $known = $this->message($offer, 'أين أنت؟', 120);
        $newer = $this->message($offer, 'عند الدوار', 60);

        $response = $this->actingAs($offer->driver)->getJson("/api/chat/{$offer->id}?after={$known->id}");

        $response->assertOk()->assertJsonPath('messages.*.id', [$newer->id])->assertJsonPath('can_send', true);
    }

    /**
     * Two people can write in the same moment, and then the lower number can be saved last.
     */
    public function test_refresh_repeats_the_messages_of_the_last_half_minute(): void
    {
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $this->createDriver());
        $late = $this->message($offer, 'نعم', 29);
        $known = $this->message($offer, 'هل أنت قريب؟', 29);

        $response = $this->actingAs($offer->driver)->getJson("/api/chat/{$offer->id}?after={$known->id}");

        $response->assertJsonPath('messages.*.id', [$late->id, $known->id]);
    }

    public function test_first_look_gets_the_whole_conversation_in_order(): void
    {
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $this->createDriver());
        $first = $this->message($offer, 'مرحبا', 86400);
        $second = $this->message($offer, 'أهلاً', 86400);

        $response = $this->actingAs($offer->driver)->getJson("/api/chat/{$offer->id}");

        $response->assertJsonPath('messages.*.id', [$first->id, $second->id]);
    }

    public function test_messages_of_another_conversation_never_come_along(): void
    {
        $rider = $this->createRider();
        $offer = $this->createOffer($this->createSpecialRequest($rider), $this->createDriver());
        $other = $this->createOffer($this->createSpecialRequest($rider), $this->createDriver());
        $this->message($other, 'لغيرك', 5);

        $response = $this->actingAs($offer->driver)->getJson("/api/chat/{$offer->id}?after=1");

        $response->assertOk()->assertJsonPath('messages', []);
    }

    private function message(SpecialOffer $offer, string $text, int $secondsAgo): ChatMessage
    {
        $message = ChatMessage::create(['offer_id' => $offer->id, 'sender_id' => $offer->request->rider_id, 'message' => $text]);
        $message->forceFill(['created_at' => now()->subSeconds($secondsAgo)])->save();

        return $message;
    }
}
