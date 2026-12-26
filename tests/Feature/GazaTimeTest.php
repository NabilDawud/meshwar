<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChatMessage;
use App\Models\DriverSchedule;
use App\Models\SpecialRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class GazaTimeTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    /**
     * Sunday 3 January, 01:30 in Gaza. The server's own clock still says Saturday.
     */
    private const string AFTER_MIDNIGHT = '2027-01-02 23:30';

    public function test_booking_for_today_after_midnight_is_saved_for_the_new_day(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $route = $this->createRoute($this->createDriver());

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertCreated()->assertJsonPath('booking.travel_date', '2027-01-03');
        $this->assertSame('2027-01-03', Booking::sole()->travel_date->toDateString());
    }

    #[TestWith(['2027-01-02', 422])]
    #[TestWith(['2027-01-03', 201])]
    #[TestWith(['2027-01-17', 201])]
    #[TestWith(['2027-01-18', 422])]
    public function test_booking_days_are_counted_from_the_day_in_gaza(string $day, int $status): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $route = $this->createRoute($this->createDriver());

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'travel_date' => $day]);

        $response->assertStatus($status);
        $this->assertSame($status === 201 ? 1 : 0, Booking::count());
    }

    public function test_riders_see_the_vehicles_of_the_new_day_after_midnight(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $driver = $this->createDriver();
        $this->createRoute($driver);
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => 6, 'is_day_off' => true]);

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('vehicles.0.travel_date', '2027-01-03')
            ->assertJsonPath('vehicles.0.is_future_date', false);
    }

    public function test_driver_sees_and_boards_the_passengers_of_the_new_day_after_midnight(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $today = $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-03']);
        $this->createBooking($today->rider, $route, ['travel_date' => '2027-01-02']);

        $list = $this->actingAs($driver)->getJson('/api/driver/manifest');
        $boarding = $this->actingAs($driver)->postJson("/api/driver/bookings/{$today->id}/confirm");

        $list->assertOk()
            ->assertJsonPath('target_date', '2027-01-03')
            ->assertJsonPath('today_count', 1)
            ->assertJsonCount(1, 'manifest');
        $boarding->assertOk();
        $this->assertSame('boarded', $today->fresh()->status);
    }

    #[TestWith(['2027-01-02', 422])]
    #[TestWith(['2027-01-03', 201])]
    public function test_special_request_after_midnight_can_be_for_the_new_day_only(string $day, int $status): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);

        $response = $this->actingAs($this->createRider())->postJson('/api/requests', [
            'origin_name' => 'دير البلح',
            'destination_name' => 'ميناء غزة',
            'departure_date' => $day,
            'departure_window' => 'صباحاً',
        ]);

        $response->assertStatus($status);
        $this->assertSame($status === 201 ? 1 : 0, SpecialRequest::count());
    }

    public function test_driver_can_end_a_special_trip_of_the_new_day_after_midnight(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($this->createRider(), ['departure_date' => '2027-01-03']);
        $this->createOffer($request, $driver, 'accepted');

        $response = $this->actingAs($driver)->postJson("/api/requests/{$request->id}/complete");

        $response->assertOk();
        $this->assertSame('completed', $request->fresh()->status);
    }

    #[TestWith(['2027-01-02 20:25', '22:25'])]
    #[TestWith(['2027-07-01 20:25', '23:25'])]
    public function test_chat_shows_the_time_in_gaza_in_winter_and_summer(string $sentAt, string $shown): void
    {
        $this->travelTo($sentAt);
        $driver = $this->createDriver();
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $driver);

        $sent = $this->actingAs($driver)->postJson("/api/chat/{$offer->id}", ['message' => 'مرحبا']);
        $read = $this->actingAs($driver)->getJson("/api/chat/{$offer->id}");

        $sent->assertJsonPath('message.time_arabic', $shown);
        $read->assertOk()->assertJsonPath('messages.0.time_arabic', $shown);
        $this->assertSame("{$sentAt}:00", DB::table('chat_messages')->where('id', ChatMessage::sole()->id)->value('created_at'));
    }

    public function test_trip_history_shows_the_time_in_gaza_to_both(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $this->createBooking($rider, $this->createRoute($driver), ['status' => 'completed']);

        $this->actingAs($rider)->getJson('/api/rider/history')->assertJsonPath('trips.0.date_arabic', '2027-01-03 01:30');
        $this->actingAs($driver)->getJson('/api/driver/history')->assertJsonPath('trips.0.date_arabic', '2027-01-03 01:30');
    }

    public function test_an_older_booking_without_a_day_shows_the_day_in_gaza_it_was_made(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $rider = $this->createRider();
        $this->createBooking($rider, $this->createRoute($this->createDriver()), ['travel_date' => null]);

        $response = $this->actingAs($rider)->getJson('/api/rider/bookings');

        $response->assertOk()->assertJsonPath('bookings.0.travel_date', '2027-01-03');
    }

    public function test_pages_opened_after_midnight_start_with_the_new_day(): void
    {
        $this->travelTo(self::AFTER_MIDNIGHT);
        $driver = $this->createDriver();
        $this->createRoute($driver);

        $this->get('/')->assertOk()->assertSee('2027-01-03')->assertDontSee('2027-01-02');
        $this->actingAs($driver)->get('/driver')->assertOk()->assertSee('دوام اليوم (الأحد)', false);
        $this->actingAs($driver)->get('/driver/manifest')->assertOk()->assertSee("todayDate: '2027-01-03'", false);
    }
}
