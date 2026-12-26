<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverSchedule;
use App\Models\LocationShare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * It is Saturday 2 January. 4 January is a Monday, day 1 of the week.
 */
class DayOffTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_driver_first_sees_how_many_riders_are_booked_on_the_day_off(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $route, ['travel_date' => '2027-01-04']);
        $this->createBooking($rider, $route, ['travel_date' => '2027-01-11']);
        $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-11']);
        $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-05']);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', $this->dayOff(1));

        $response->assertConflict()
            ->assertJsonPath('needs_confirmation', true)
            ->assertJsonPath('riders', 2);
        $this->assertStringContainsString('الإثنين', $response->json('error'));
        $this->assertSame(0, DriverSchedule::count());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_after_the_driver_agrees_only_the_bookings_of_that_day_are_cancelled_and_told(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $secondRoute = $this->createRoute($driver, ['is_active' => false]);
        $rider = $this->createRider();
        $monday = $this->createBooking($rider, $route, ['travel_date' => '2027-01-04']);
        $nextMonday = $this->createBooking($this->createRider(), $secondRoute, ['travel_date' => '2027-01-11']);
        $staying = [
            $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-05']),
            $this->createBooking($this->createRider(), $this->createRoute($this->createDriver()), ['travel_date' => '2027-01-04']),
        ];

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', [...$this->dayOff(1), 'confirmed' => true]);

        $response->assertOk();
        $this->assertTrue(DriverSchedule::sole()->is_day_off);
        foreach ([$monday, $nextMonday] as $booking) {
            $this->assertSame(['cancelled_by_driver', Booking::DAY_OFF], [$booking->fresh()->status, $booking->fresh()->cancellation_reason]);
            $this->assertSame(1, $booking->rider->notifications()->count());
        }
        foreach ($staying as $booking) {
            $this->assertSame('confirmed', $booking->fresh()->status);
            $this->assertSame(0, $booking->rider->notifications()->count());
        }
        $this->assertStringContainsString('2027-01-04', $rider->notifications()->sole()->data['message']);
        $this->actingAs($rider)->getJson('/api/rider/bookings')->assertJsonPath('bookings.0.status_arabic', 'ملغي من السائق');
    }

    public function test_saving_a_day_that_was_already_off_leaves_its_bookings_alone(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => 1, 'is_day_off' => true]);
        $booking = $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-04']);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', $this->dayOff(1));

        $response->assertOk();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_a_live_trip_today_keeps_todays_riders_when_the_weekday_becomes_a_day_off(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, ['is_trip_active' => true, 'last_latitude' => 31.4485, 'last_longitude' => 34.3912, 'last_position_at' => now()]);
        $today = $this->createBooking($this->createRider(), $route);
        $nextWeek = $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-09']);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', [...$this->dayOff(6), 'confirmed' => true]);

        $response->assertOk();
        $this->assertSame('confirmed', $today->fresh()->status);
        $this->assertSame('cancelled_by_driver', $nextWeek->fresh()->status);
    }

    public function test_a_day_keeps_its_route_and_hours_while_it_is_off(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $planned = $this->createRoute($driver, ['is_active' => false]);
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => 1, 'route_id' => $planned->id, 'start_time' => '08:00', 'end_time' => '14:00']);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', $this->dayOff(1));

        $response->assertOk();
        $this->assertSame(
            ['route_id' => $planned->id, 'start_time' => '08:00', 'end_time' => '14:00', 'is_day_off' => true],
            DriverSchedule::sole()->only(['route_id', 'start_time', 'end_time', 'is_day_off']),
        );
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_saving_a_route_leaves_a_driver_who_is_off_today_off(bool $namesTheRoute): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, ['status' => 'skip_work']);

        $response = $this->actingAs($driver)->postJson('/api/driver/route', [
            ...($namesTheRoute ? ['id' => $route->id] : []),
            'name' => 'اسم جديد',
            'first_trip_time' => '08:00',
            'stops' => [
                ['order' => 1, 'id' => 'gaza_seaport', 'name' => 'ميناء غزة'],
                ['order' => 2, 'id' => 'gaza_al_saraya', 'name' => 'مفترق السرايا'],
            ],
        ]);

        $response->assertOk();
        $this->assertSame(['اسم جديد', 'skip_work'], [$route->fresh()->name, $route->fresh()->status]);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('count', 0);
    }

    public function test_taking_today_off_asks_first_and_then_tells_todays_riders(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $rider = $this->createRider();
        $today = $this->createBooking($rider, $route);
        $share = LocationShare::create(['booking_id' => $today->id, 'rider_id' => $rider->id, 'driver_id' => $driver->id, 'status' => 'active', 'last_latitude' => 31.4, 'last_longitude' => 34.3, 'expires_at' => now()->addMinutes(10)]);
        $tomorrow = $this->createBooking($this->createRider(), $route, ['travel_date' => '2027-01-03']);

        $question = $this->actingAs($driver)->postJson('/api/driver/route/status', ['status' => 'skip_work']);

        $question->assertConflict()->assertJsonPath('riders', 1);
        $this->assertSame('on_route', $route->fresh()->status);
        $this->assertSame('confirmed', $today->fresh()->status);

        $answer = $this->actingAs($driver)->postJson('/api/driver/route/status', ['status' => 'skip_work', 'confirmed' => true]);

        $answer->assertOk();
        $this->assertSame('skip_work', $route->fresh()->status);
        $this->assertSame('cancelled_by_driver', $today->fresh()->status);
        $this->assertSame(['ended', null], [$share->fresh()->status, $share->fresh()->last_latitude]);
        $this->assertSame(1, $rider->notifications()->count());
        $this->assertSame('confirmed', $tomorrow->fresh()->status);
    }

    #[TestWith(['off_route', 'confirmed'])]
    #[TestWith(['skip_work', 'boarded'])]
    public function test_leaving_the_route_for_a_while_or_having_a_passenger_on_board_cancels_nothing(string $status, string $booked): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $booking = $this->createBooking($this->createRider(), $route, ['status' => $booked]);

        $response = $this->actingAs($driver)->postJson('/api/driver/route/status', ['status' => $status]);

        $response->assertOk();
        $this->assertSame($status, $route->fresh()->status);
        $this->assertSame($booked, $booking->fresh()->status);
    }

    /**
     * @return array<string, mixed>
     */
    private function dayOff(int $dayOfWeek): array
    {
        return ['schedules' => [['day_of_week' => $dayOfWeek, 'is_day_off' => true]]];
    }
}
