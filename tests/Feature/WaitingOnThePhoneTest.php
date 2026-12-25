<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChatMessage;
use App\Models\SpecialOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * What people send waits on the phone until our server has saved it. The phone's own part is tested in tests/js.
 */
class WaitingOnThePhoneTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_no_page_starts_twice(): void
    {
        $startsTwice = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($view): bool => str_contains($view->getContents(), 'x-init="init()"'))
            ->map(fn ($view): string => $view->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $startsTwice, 'Alpine already calls init() by itself.');
    }

    public function test_no_page_talks_to_the_server_in_its_own_way(): void
    {
        $onTheirOwn = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($view): bool => preg_match('/(?<![\w.])fetch\(/', $view->getContents()) === 1)
            ->map(fn ($view): string => $view->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $onTheirOwn, 'Use server.get, server.post or outbox.add, so people always hear why something failed.');
    }

    public function test_no_page_calls_a_list_empty_when_it_could_not_be_loaded(): void
    {
        $saysEmpty = collect(File::allFiles(resource_path('views')))
            ->flatMap(fn ($view): array => preg_match_all('/"!loading && [^"]*length === 0[^"]*"/', $view->getContents(), $states) ? $states[0] : []);

        $this->assertGreaterThanOrEqual(7, $saysEmpty->count());
        $this->assertSame([], $saysEmpty->reject(fn (string $state): bool => str_contains($state, '!loadProblem'))->values()->all());
    }

    #[TestWith([null, '/'])]
    #[TestWith(['rider', '/'])]
    #[TestWith(['rider', '/bookings'])]
    #[TestWith(['rider', '/profile'])]
    #[TestWith(['driver', '/driver'])]
    #[TestWith(['driver', '/driver/manifest'])]
    #[TestWith(['driver', '/driver/route'])]
    #[TestWith(['driver', '/driver/vehicle'])]
    #[TestWith(['driver', '/driver/schedule'])]
    public function test_every_page_shows_what_is_still_waiting(?string $role, string $address): void
    {
        $person = match ($role) {
            'rider' => $this->createRider(),
            'driver' => $this->createDriver(),
            null => null,
        };

        $response = ($person instanceof User ? $this->actingAs($person) : $this)->get($address);

        $response->assertOk()->assertSee('x-data="waitingPanel()"', escape: false);
    }

    public function test_waiting_booking_is_refused_with_a_clear_reason_when_its_day_has_passed(): void
    {
        $route = $this->createRoute($this->createDriver());

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', [
            'route_id' => $route->id,
            'travel_date' => today()->subDay()->toDateString(),
            'seats' => 1,
            'client_mutation_id' => 'waited-too-long',
        ]);

        $response->assertUnprocessable()->assertJsonPath('message', 'مضى موعد هذه الرحلة. اختر اليوم أو يوماً بعده.');
        $this->assertSame(0, Booking::count());
    }

    public function test_offer_that_was_saved_is_recognised_when_the_phone_sends_it_again_after_the_rider_accepted_it(): void
    {
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($this->createRider());
        $offer = ['price_ils' => 60, 'client_mutation_id' => 'offer-1'];
        $this->actingAs($driver)->postJson("/api/requests/{$request->id}/offers", $offer);
        $request->update(['status' => 'accepted', 'accepted_offer_id' => SpecialOffer::value('id')]);

        $response = $this->postJson("/api/requests/{$request->id}/offers", $offer);

        $response->assertOk()->assertJsonPath('already_synced', true);
        $this->assertSame(1, SpecialOffer::count());
    }

    public function test_message_that_was_saved_is_recognised_when_the_phone_sends_it_again_after_the_chat_closed(): void
    {
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($this->createRider());
        $offer = $this->createOffer($request, $driver);
        $message = ['message' => 'أنا في الطريق', 'client_mutation_id' => 'message-1'];
        $this->actingAs($driver)->postJson("/api/chat/{$offer->id}", $message);
        $this->createOffer($request, $this->createDriver(), 'accepted');

        $response = $this->postJson("/api/chat/{$offer->id}", $message);

        $response->assertOk()->assertJsonPath('already_synced', true);
        $this->assertSame(1, ChatMessage::count());
    }

    public function test_chat_names_the_mark_of_each_message_so_the_phone_knows_which_ones_arrived(): void
    {
        $driver = $this->createDriver();
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $driver);
        $this->actingAs($driver)->postJson("/api/chat/{$offer->id}", ['message' => 'نعم', 'client_mutation_id' => 'message-1']);

        $response = $this->getJson("/api/chat/{$offer->id}");

        $response->assertOk()->assertJsonPath('messages.0.client_mutation_id', 'message-1');
    }

    #[TestWith(['/api/rider/bookings'])]
    #[TestWith(['/api/driver/manifest'])]
    #[TestWith(['/api/requests'])]
    #[TestWith(['/api/notifications'])]
    public function test_list_tells_a_signed_out_phone_so_instead_of_sending_a_page(string $list): void
    {
        $response = $this->get($list);

        $response->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
    }

    public function test_offline_copy_of_the_home_page_keeps_the_files_it_needs(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("'/build/assets/'", $worker);
    }
}
