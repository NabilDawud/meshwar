<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChatMessage;
use App\Models\SpecialRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class UnusualInputTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['abc'])]
    #[TestWith(['1.5'])]
    #[TestWith(['99999999999999999999999'])]
    public function test_every_address_with_a_strange_number_is_not_found(string $number): void
    {
        $people = [$this->createAdmin(), tap($this->createDriver(), fn ($driver) => $this->createRoute($driver))];
        $addresses = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route): bool => preg_match('/\{(id|offer_id|offerId|account|stop)\}/', $route->uri()) === 1);
        $answers = [];

        foreach ($addresses as $route) {
            $address = '/'.preg_replace(['/\{(status|change|state)\}/', '/\{\w+\}/'], ['open', $number], $route->uri());
            $address = str_contains($address, 'accounts') ? str_replace('/open', '/suspend', $address) : $address;
            foreach ($people as $person) {
                $answers["{$person->role} {$route->methods()[0]} {$address}"] = $this->actingAs($person)->json($route->methods()[0], $address)->status();
            }
        }

        $this->assertGreaterThan(30, count($answers));
        $this->assertSame([], array_filter($answers, fn (int $status): bool => ! in_array($status, [403, 404], true)));
    }

    #[TestWith(['page=99999999999999999999'])]
    #[TestWith(['page=9223372036854775807'])]
    #[TestWith(['page=-1'])]
    #[TestWith(['date[]=2027-01-02'])]
    #[TestWith(['q[]=x'])]
    #[TestWith(['role[]=rider'])]
    #[TestWith(['date=9999999-99-99'])]
    #[TestWith(['date=0000-00-00'])]
    #[TestWith(['date=99999-01-01'])]
    public function test_no_page_or_list_breaks_on_a_strange_question(string $question): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $people = [$this->createAdmin(), $driver];
        $addresses = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route): bool => $route->methods()[0] === 'GET' && ! str_contains($route->uri(), '{'));
        $answers = [];

        foreach ($addresses as $route) {
            foreach ($people as $person) {
                $answers["{$person->role} /{$route->uri()}"] = $this->actingAs($person)->get("/{$route->uri()}?{$question}")->status();
            }
        }

        $this->assertGreaterThan(30, count($answers));
        $this->assertSame([], array_filter($answers, fn (int $status): bool => $status >= 500));
    }

    #[TestWith(['/api/bookings/abc/cancel'])]
    #[TestWith(['/api/bookings/99999999999999999999999/cancel'])]
    #[TestWith(['/api/bookings/123456/cancel'])]
    #[TestWith(['/api/there-is-nothing-here'])]
    public function test_what_does_not_exist_is_answered_in_arabic(string $address): void
    {
        $rider = $this->createRider();

        $answer = $this->actingAs($rider)->postJson($address);

        $answer->assertNotFound()->assertExactJson(['ok' => false, 'error' => 'لم نجد ما تطلبه. ربما حُذف أو تغيّر عنوانه.', 'message' => 'لم نجد ما تطلبه. ربما حُذف أو تغيّر عنوانه.']);
    }

    public function test_a_list_instead_of_one_value_in_the_address_is_refused_in_arabic(): void
    {
        $answer = $this->getJson('/api/rides/active-vehicles?date[]=2027-01-02');
        $page = $this->get('/plan?from[]=x');

        $answer->assertUnprocessable()->assertJsonPath('error', 'في العنوان قيمة غير مفهومة. افتح الصفحة من جديد.');
        $page->assertNotFound();
    }

    /**
     * @return array<string, array{list<string>|string}>
     */
    public static function strangeReasons(): array
    {
        return ['a list' => [['سبب', 'آخر']], 'a very long text' => [str_repeat('س', 5000)]];
    }

    /**
     * @param  list<string>|string  $reason
     */
    #[DataProvider('strangeReasons')]
    public function test_a_driver_can_not_cancel_with_a_strange_reason(array|string $reason): void
    {
        $driver = $this->createDriver();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($driver));

        $answer = $this->actingAs($driver)->postJson("/api/driver/bookings/{$booking->id}/cancel", ['reason' => $reason]);

        $answer->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_a_list_instead_of_one_number_in_a_form_is_refused(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $booking = $this->createBooking($this->createRider(), $route);

        $answers = [
            $this->actingAs($booking->rider)->postJson('/api/bookings', ['route_id' => [$route->id]]),
            $this->actingAs($driver)->postJson('/api/location-shares/request', ['booking_id' => [$booking->id]]),
            $this->actingAs($driver)->postJson('/api/driver/route', ['id' => [$route->id], 'name' => 'خط', 'first_trip_time' => '07:00', 'stops' => $route->stops]),
        ];

        $this->assertSame([422, 422, 422], array_map(fn ($answer): int => $answer->status(), $answers));
    }

    public function test_two_people_can_use_the_same_mark_for_what_they_send(): void
    {
        $route = $this->createRoute($this->createDriver());
        $riders = [$this->createRider(), $this->createRider()];
        $drivers = [$this->createDriver(), $this->createDriver()];
        $mark = ['client_mutation_id' => 'same-mark'];
        $trip = ['origin_name' => 'دير البلح', 'destination_name' => 'غزة', 'departure_date' => today()->toDateString(), 'departure_window' => 'صباحاً'];
        $statuses = [];

        foreach ($riders as $rider) {
            $statuses[] = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $route->id, ...$mark])->status();
            $statuses[] = $this->actingAs($rider)->postJson('/api/requests', [...$trip, ...$mark])->status();
        }
        $request = SpecialRequest::query()->firstOrFail();
        foreach ($drivers as $driver) {
            $statuses[] = $this->actingAs($driver)->postJson("/api/requests/{$request->id}/offers", ['price_ils' => 40, ...$mark])->status();
        }
        $offer = $request->offers()->firstOrFail();
        foreach ([$request->rider, $offer->driver] as $person) {
            $statuses[] = $this->actingAs($person)->postJson("/api/chat/{$offer->id}", ['message' => 'مرحباً', ...$mark])->status();
        }

        $this->assertSame(array_fill(0, 8, 201), $statuses);
        $this->assertSame([2, 2, 2, 2], [Booking::query()->count(), SpecialRequest::query()->count(), $request->offers()->count(), ChatMessage::query()->count()]);
    }

    public function test_the_same_person_sending_twice_still_saves_once(): void
    {
        $route = $this->createRoute($this->createDriver());
        $rider = $this->createRider();
        $booking = ['route_id' => $route->id, 'client_mutation_id' => 'same-mark'];
        $this->actingAs($rider)->postJson('/api/bookings', $booking)->assertCreated();

        $again = $this->actingAs($rider)->postJson('/api/bookings', $booking);

        $again->assertOk()->assertJsonPath('already_synced', true);
        $this->assertSame(1, Booking::query()->count());
    }
}
