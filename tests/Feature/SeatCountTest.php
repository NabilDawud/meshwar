<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * A driver has one vehicle, so its seats are counted once a day, whatever the route is. A seat is taken from the booking
 * until the passenger gets off.
 */
class SeatCountTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const array LIVE = ['is_trip_active' => true, 'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_landmark' => 'دير البلح'];

    #[TestWith(['confirmed', 0])]
    #[TestWith(['boarded', 0])]
    #[TestWith(['completed', 4])]
    #[TestWith(['cancelled_by_driver', 4])]
    public function test_every_screen_counts_a_seat_until_the_passenger_gets_off(string $status, int $free): void
    {
        $driver = $this->createDriver(['seat_count' => 4]);
        $route = $this->createRoute($driver, [...self::LIVE, 'last_position_at' => now()]);
        $this->createBooking($this->createRider(), $route, ['seats' => 4, 'status' => $status]);

        $list = $this->get('/api/rides/active-vehicles');
        $pins = $this->get('/api/rides/map-pins');
        $manifest = $this->actingAs($driver)->get('/api/driver/manifest');

        $list->assertJsonPath('vehicles.0.free_seats', $free);
        $pins->assertJsonPath('pins.0.free_seats', $free);
        $manifest->assertJsonPath('free_seats', $free)->assertJsonPath('booked_seats', 4 - $free);
    }

    public function test_seat_of_a_passenger_on_board_can_not_be_booked_again(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 4]));
        $this->createBooking($this->createRider(), $route, ['seats' => 4, 'status' => 'boarded']);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertUnprocessable()->assertJsonPath('free_seats', 0);
        $this->assertSame(1, Booking::count());
    }

    public function test_two_routes_of_one_vehicle_share_its_seats_on_the_same_day(): void
    {
        $driver = $this->createDriver(['seat_count' => 4]);
        $morning = $this->createRoute($driver);
        $evening = $this->createRoute($driver, ['name' => 'خط المساء', 'is_active' => false]);
        $this->createBooking($this->createRider(), $evening, ['seats' => 3]);
        $rider = $this->createRider();

        $tooMany = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $morning->id, 'seats' => 2]);
        $lastSeat = $this->postJson('/api/bookings', ['route_id' => $morning->id, 'seats' => 1]);

        $tooMany->assertUnprocessable()->assertJsonPath('free_seats', 1);
        $lastSeat->assertCreated();
        $this->get('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 0);
    }

    public function test_older_booking_without_a_day_takes_its_seats_today_only(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 4]));
        $this->createBooking($this->createRider(), $route, ['seats' => 3, 'travel_date' => null]);

        $today = $this->get('/api/rides/active-vehicles');
        $tomorrow = $this->get('/api/rides/active-vehicles?date='.today()->addDay()->toDateString());

        $today->assertJsonPath('vehicles.0.free_seats', 1);
        $tomorrow->assertJsonPath('vehicles.0.free_seats', 4);
    }

    public function test_another_day_and_another_vehicle_have_their_own_seats(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 4]));
        $this->createBooking($this->createRider(), $route, ['seats' => 4, 'travel_date' => today()->addDay()]);
        $other = $this->createRoute($this->createDriver(['seat_count' => 4]));
        $this->createBooking($this->createRider(), $other, ['seats' => 4]);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'seats' => 4]);

        $response->assertCreated();
    }

    public function test_passenger_list_shows_the_riders_of_every_route_of_that_day(): void
    {
        $driver = $this->createDriver(['seat_count' => 7]);
        $morning = $this->createRoute($driver);
        $evening = $this->createRoute($driver, ['name' => 'خط المساء', 'is_active' => false]);
        $first = $this->createBooking($this->createRider(), $morning, ['seats' => 2]);
        $second = $this->createBooking($this->createRider(), $evening, ['seats' => 1, 'status' => 'boarded']);
        $third = $this->createBooking($this->createRider(), $morning, ['seats' => 1]);
        $this->createBooking($this->createRider(), $evening, ['travel_date' => today()->addDay()]);

        $manifest = $this->actingAs($driver)->get('/api/driver/manifest');

        $manifest->assertOk()
            ->assertJsonPath('manifest.*.id', [$third->id, $first->id, $second->id])
            ->assertJsonPath('manifest.*.route_name', [$morning->name, $morning->name, 'خط المساء'])
            ->assertJsonPath('booked_seats', 4)
            ->assertJsonPath('free_seats', 3)
            ->assertJsonPath('today_count', 3)
            ->assertJsonPath('tomorrow_count', 1);
    }

    public function test_passenger_list_never_shows_riders_of_another_driver(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $this->createBooking($this->createRider(), $this->createRoute($this->createDriver()));

        $manifest = $this->actingAs($driver)->get('/api/driver/manifest');

        $manifest->assertJsonPath('manifest', [])->assertJsonPath('booked_seats', 0)->assertJsonPath('today_count', 0);
    }
}
