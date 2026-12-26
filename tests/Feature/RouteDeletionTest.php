<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\DriverSchedule;
use App\Models\TripRating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesTransitData;
use Tests\TestCase;

class RouteDeletionTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_driver_first_sees_how_many_riders_are_booked_and_nothing_is_deleted(): void
    {
        [$driver, $route] = $this->driverWithTwoRoutes();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $route);
        $this->createBooking($rider, $route, ['travel_date' => today()->addDays(3)]);
        $this->createBooking($this->createRider(), $route, ['travel_date' => today()->addDays(3)]);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}");

        $response->assertConflict()
            ->assertJsonPath('needs_confirmation', true)
            ->assertJsonPath('riders', 2);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertNotNull($route->fresh());
        $this->assertSame(0, $rider->notifications()->count());
    }

    public function test_after_the_driver_agrees_riders_are_told_and_only_this_routes_bookings_are_cancelled(): void
    {
        [$driver, $route, $otherRoute] = $this->driverWithTwoRoutes();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $route, ['travel_date' => '2027-01-05']);
        $onOtherRoute = $this->createBooking($this->createRider(), $otherRoute);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}?confirmed=1");

        $response->assertOk();
        $this->assertSame(['cancelled_by_driver', Booking::ROUTE_GONE], [$booking->fresh()->status, $booking->fresh()->cancellation_reason]);
        $this->assertSame('confirmed', $onOtherRoute->fresh()->status);
        $this->assertSame(0, $onOtherRoute->rider->notifications()->count());
        $notice = $rider->notifications()->sole()->data['message'];
        $this->assertStringContainsString('2027-01-05', $notice);
        $this->assertStringContainsString($route->name, $notice);
    }

    public function test_past_trips_and_their_ratings_stay_in_both_histories(): void
    {
        [$driver, $route] = $this->driverWithTwoRoutes();
        $rider = $this->createRider();
        $trip = $this->createBooking($rider, $route, ['status' => 'completed']);
        TripRating::create(['rider_id' => $rider->id, 'driver_id' => $driver->id, 'booking_id' => $trip->id, 'rating' => 5]);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}");

        $response->assertOk();
        $this->actingAs($rider)->getJson('/api/rider/history')
            ->assertJsonPath('trips.0.id', $trip->id)
            ->assertJsonPath('trips.0.driver.name', $driver->name)
            ->assertJsonPath('trips.0.rating.rating', 5);
        $this->actingAs($driver)->getJson('/api/driver/history')->assertJsonPath('trips.0.id', $trip->id);
        $this->actingAs($rider)->getJson('/api/rider/bookings')->assertJsonPath('bookings.0.route.name', $route->name);
    }

    public function test_a_deleted_route_is_gone_for_the_driver_and_for_riders(): void
    {
        [$driver, $route, $otherRoute] = $this->driverWithTwoRoutes();
        $this->createBooking($this->createRider(), $route, ['status' => 'completed']);

        $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}")->assertOk();

        $this->actingAs($driver)->getJson('/api/driver/routes')->assertJsonPath('count', 1);
        $this->getJson('/api/routes/graph')->assertJsonPath('count', 1);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.route_id', $otherRoute->id);
        $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id])->assertUnprocessable();
        $this->actingAs($driver)->postJson('/api/driver/schedules', ['schedules' => [['day_of_week' => 1, 'route_id' => $route->id]]])->assertUnprocessable();
    }

    public function test_days_planned_on_a_deleted_route_and_its_live_trip_go_to_the_main_route(): void
    {
        [$driver, $route, $otherRoute] = $this->driverWithTwoRoutes();
        $this->createBooking($this->createRider(), $route, ['status' => 'completed']);
        $route->update(['is_trip_active' => true, 'last_latitude' => 31.4485, 'last_longitude' => 34.3912, 'last_position_at' => now()]);
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => 6, 'route_id' => $route->id]);

        $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}")->assertOk();

        $this->assertNull(DriverSchedule::sole()->route_id);
        $this->assertTrue($otherRoute->fresh()->is_active);
        $deleted = DriverRoute::withTrashed()->find($route->id);
        $this->assertSame([false, false, null], [$deleted->is_active, $deleted->is_trip_active, $deleted->last_latitude]);
        $this->actingAs($driver->fresh())->postJson('/api/driver/position', ['lat' => 31.4485, 'lng' => 34.3912, 'is_trip_active' => true])
            ->assertOk()
            ->assertJsonPath('route_id', $otherRoute->id);
    }

    public function test_a_driver_who_is_off_today_stays_off_after_deleting_todays_route(): void
    {
        [$driver, $route, $otherRoute] = $this->driverWithTwoRoutes();
        $route->update(['status' => 'skip_work']);

        $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}")->assertOk();

        $this->assertSame('skip_work', $otherRoute->fresh()->status);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('count', 0);
    }

    public function test_an_old_booking_left_on_board_does_not_keep_a_route_forever(): void
    {
        [$driver, $route] = $this->driverWithTwoRoutes();
        $this->createBooking($this->createRider(), $route, ['status' => 'boarded', 'travel_date' => '2026-12-20']);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}");

        $response->assertOk();
        $this->assertSoftDeleted($route);
    }

    public function test_a_route_cannot_be_deleted_while_a_passenger_is_on_board(): void
    {
        [$driver, $route] = $this->driverWithTwoRoutes();
        $booking = $this->createBooking($this->createRider(), $route, ['status' => 'boarded']);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$route->id}?confirmed=1");

        $response->assertUnprocessable();
        $this->assertSame('boarded', $booking->fresh()->status);
        $this->assertNotNull($route->fresh());
    }

    public function test_a_driver_cannot_delete_the_route_of_another_driver(): void
    {
        [, $route] = $this->driverWithTwoRoutes();
        [$otherDriver] = $this->driverWithTwoRoutes();

        $response = $this->actingAs($otherDriver)->deleteJson("/api/driver/routes/{$route->id}?confirmed=1");

        $response->assertNotFound();
        $this->assertNotNull($route->fresh());
    }

    /**
     * @return array{0: User, 1: DriverRoute, 2: DriverRoute}
     */
    private function driverWithTwoRoutes(): array
    {
        $driver = $this->createDriver();

        return [$driver, $this->createRoute($driver), $this->createRoute($driver, ['name' => 'الخط الثاني', 'is_active' => false])];
    }
}
