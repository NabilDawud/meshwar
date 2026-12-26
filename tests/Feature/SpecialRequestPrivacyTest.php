<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\SpecialOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class SpecialRequestPrivacyTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string CLOSED = 'أُغلقت هذه المحادثة لأن هذا العرض لم يعد قائماً.';

    public function test_any_driver_can_open_a_request_that_is_waiting_for_offers(): void
    {
        $request = $this->createSpecialRequest($this->createRider(), ['notes' => 'معي حقيبتان']);

        $this->actingAs($this->createDriver())->getJson("/api/requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('request.notes', 'معي حقيبتان')
            ->assertJsonPath('request.rider_phone', null);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    #[TestWith([['status' => 'accepted']])]
    #[TestWith([['status' => 'completed']])]
    #[TestWith([['status' => 'cancelled']])]
    #[TestWith([['departure_date' => '2020-01-01']])]
    public function test_driver_without_an_offer_cannot_open_a_request_that_is_over(array $state): void
    {
        $request = $this->createSpecialRequest($this->createRider(), $state);

        $this->actingAs($this->createDriver())->getJson("/api/requests/{$request->id}")
            ->assertForbidden()
            ->assertExactJson(['error' => 'غير مصرح لك بعرض هذا الطلب']);
    }

    #[TestWith(['accepted'])]
    #[TestWith(['rejected'])]
    public function test_driver_who_made_an_offer_can_still_open_the_request(string $offerStatus): void
    {
        $request = $this->createSpecialRequest($this->createRider(), ['status' => 'completed', 'departure_date' => today()->subWeek()]);
        $driver = $this->createDriver();
        $this->createOffer($request, $driver, $offerStatus);

        $this->actingAs($driver)->getJson("/api/requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('request.my_offer.status', $offerStatus);
    }

    #[TestWith(['all', 1])]
    #[TestWith(['open', 0])]
    public function test_list_leaves_out_requests_whose_day_has_passed_unless_the_driver_made_an_offer(string $tab, int $expected): void
    {
        $rider = $this->createRider();
        $driver = $this->createDriver();
        $this->createSpecialRequest($rider, ['departure_date' => today()->subDay()]);
        $answered = $this->createSpecialRequest($rider, ['departure_date' => today()->subDay()]);
        $this->createOffer($answered, $driver);

        $response = $this->actingAs($driver)->getJson("/api/requests?page=1&tab={$tab}")->assertOk();

        $response->assertJsonCount($expected, 'requests')->assertJsonPath('open_opportunities_count', 0);
        if ($expected === 1) {
            $response->assertJsonPath('requests.0.id', $answered->id);
        }
    }

    public function test_offer_on_a_request_whose_day_has_passed_is_refused(): void
    {
        $request = $this->createSpecialRequest($this->createRider(), ['departure_date' => today()->subDay()]);

        $this->actingAs($this->createDriver())->postJson("/api/requests/{$request->id}/offers", ['price_ils' => 50])
            ->assertUnprocessable();

        $this->assertSame(0, SpecialOffer::count());
    }

    public function test_both_sides_can_write_while_the_rider_compares_offers(): void
    {
        [$rider, , $driver, , $offer] = $this->twoOffers();

        $this->actingAs($rider)->postJson("/api/chat/{$offer->id}", ['message' => 'أين نلتقي؟'])->assertCreated();
        $this->actingAs($driver)->postJson("/api/chat/{$offer->id}", ['message' => 'عند الدوار'])->assertCreated();

        $this->actingAs($driver)->getJson("/api/chat/{$offer->id}")->assertOk()->assertJsonPath('can_send', true);
    }

    #[TestWith(['rider'])]
    #[TestWith(['driver'])]
    public function test_nobody_can_write_to_a_driver_who_was_not_chosen_or_get_messages_from_them(string $sender): void
    {
        [$rider, $chosenDriver, $otherDriver, $chosenOffer, $otherOffer] = $this->twoOffers();
        $this->actingAs($rider)->postJson("/api/requests/{$chosenOffer->request_id}/offers/{$chosenOffer->id}/accept", ['price_ils' => 40])->assertOk();
        $notifications = $rider->notifications()->count();

        $this->actingAs($sender === 'rider' ? $rider : $otherDriver);
        $this->postJson("/api/chat/{$otherOffer->id}", ['message' => 'مرحبا'])
            ->assertUnprocessable()
            ->assertJsonPath('error', self::CLOSED);

        $this->getJson("/api/chat/{$otherOffer->id}")->assertOk()->assertJsonPath('can_send', false);
        $this->assertSame(0, ChatMessage::count());
        $this->assertSame($notifications, $rider->notifications()->count());
    }

    #[TestWith(['accepted'])]
    #[TestWith(['completed'])]
    public function test_rider_and_chosen_driver_can_keep_writing(string $status): void
    {
        [$rider, $chosenDriver, , $chosenOffer] = $this->twoOffers();
        $this->actingAs($rider)->postJson("/api/requests/{$chosenOffer->request_id}/offers/{$chosenOffer->id}/accept", ['price_ils' => 40])->assertOk();
        $chosenOffer->request->update(['status' => $status]);

        $this->actingAs($rider)->postJson("/api/chat/{$chosenOffer->id}", ['message' => 'نسيت حقيبتي'])->assertCreated();
        $this->actingAs($chosenDriver)->postJson("/api/chat/{$chosenOffer->id}", ['message' => 'هي معي'])->assertCreated();

        $this->getJson("/api/chat/{$chosenOffer->id}")->assertOk()
            ->assertJsonPath('can_send', true)
            ->assertJsonCount(2, 'messages');
    }

    /**
     * @return array{User, User, User, SpecialOffer, SpecialOffer}
     */
    private function twoOffers(): array
    {
        $rider = $this->createRider();
        $chosenDriver = $this->createDriver();
        $otherDriver = $this->createDriver();
        $request = $this->createSpecialRequest($rider);

        return [$rider, $chosenDriver, $otherDriver, $this->createOffer($request, $chosenDriver), $this->createOffer($request, $otherDriver)];
    }

    #[TestWith(['pending'])]
    #[TestWith(['rejected'])]
    public function test_rider_does_not_see_the_number_of_a_driver_whose_offer_is_not_accepted(string $offerStatus): void
    {
        $rider = $this->createRider();
        $driver = $this->driverWithNumber('0599111222');
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $driver, $offerStatus);

        $page = $this->actingAs($rider)->getJson("/api/requests/{$request->id}");
        $list = $this->actingAs($rider)->getJson('/api/requests');
        $chat = $this->actingAs($rider)->getJson("/api/chat/{$offer->id}");

        $page->assertOk()->assertJsonPath('request.offers.0.driver.phone', null)->assertJsonPath('request.offers.0.driver.can_call', false);
        $chat->assertOk()->assertJsonPath('other_party.phone', null)->assertJsonPath('other_party.can_call', false);
        foreach ([$page, $list, $chat] as $answer) {
            $this->assertStringNotContainsString('599111222', $answer->assertOk()->content());
        }
    }

    public function test_accepting_an_offer_shows_the_number_of_that_driver_only(): void
    {
        $rider = $this->createRider();
        $chosen = $this->driverWithNumber('0599111222');
        $other = $this->driverWithNumber('0599333444');
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $chosen);
        $this->createOffer($request, $other);

        $answer = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/offers/{$offer->id}/accept", ['price_ils' => $offer->price_ils]);
        $chat = $this->actingAs($rider)->getJson("/api/chat/{$offer->id}");

        $phones = collect($answer->assertOk()->json('request.offers'))->pluck('driver.phone', 'driver.id')->all();
        $this->assertSame(['0599111222', null], [$phones[$chosen->id], $phones[$other->id]]);
        $chat->assertOk()->assertJsonPath('other_party.phone', '0599111222')->assertJsonPath('other_party.can_call', true);
    }

    public function test_cancelling_an_agreed_trip_hides_the_number_of_the_driver_again(): void
    {
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $this->driverWithNumber('0599111222'), 'accepted');

        $answer = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/cancel");
        $chat = $this->actingAs($rider)->getJson("/api/chat/{$offer->id}");

        $answer->assertOk()->assertJsonPath('request.offers.0.driver.phone', null);
        $chat->assertOk()->assertJsonPath('other_party.phone', null);
    }

    private function driverWithNumber(string $phone): User
    {
        $driver = $this->createDriver();
        $driver->update(['phone' => $phone]);

        return $driver;
    }
}
