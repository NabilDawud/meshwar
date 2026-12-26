<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * The server says no, and why, before it confirms a trip that can't happen.
 */
class BookingRefusalTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['off_route', 'السائق خارج الخط اليوم. اختر مركبة أخرى أو يوماً آخر.'])]
    #[TestWith(['skip_work', 'السائق لا يعمل اليوم. اختر مركبة أخرى أو يوماً آخر.'])]
    public function test_booking_for_today_is_refused_when_the_driver_is_not_working(string $status, string $why): void
    {
        $route = $this->createRoute($this->createDriver(), ['status' => $status]);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertUnprocessable()->assertJsonPath('error', $why);
        $this->assertSame(0, Booking::count());
    }

    public function test_status_of_today_does_not_stop_a_booking_for_tomorrow(): void
    {
        $route = $this->createRoute($this->createDriver(), ['status' => 'skip_work']);
        $this->workEveryDay($route->driver_id);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'travel_date' => today()->addDay()->toDateString()]);

        $response->assertCreated();
    }

    #[TestWith([0])]
    #[TestWith([1])]
    public function test_vehicle_in_maintenance_can_not_be_booked_for_any_day(int $daysAhead): void
    {
        $driver = $this->createDriver(['status' => 'maintenance']);
        $route = $this->createRoute($driver);
        $this->workEveryDay($driver->id);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'travel_date' => today()->addDays($daysAhead)->toDateString()]);

        $response->assertUnprocessable()->assertJsonPath('error', 'هذه المركبة في الصيانة الآن. اختر مركبة أخرى.');
        $this->assertSame(0, Booking::count());
    }

    #[TestWith([0])]
    #[TestWith([3])]
    public function test_weekly_day_off_can_not_be_booked(int $daysAhead): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $day = today()->addDays($daysAhead);
        $this->workEveryDay($driver->id, exceptOn: $day->dayOfWeek);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'travel_date' => $day->toDateString()]);

        $response->assertUnprocessable()->assertJsonPath('error', 'هذا اليوم إجازة السائق الأسبوعية. اختر مركبة أخرى أو يوماً آخر.');
        $this->assertSame(0, Booking::count());
    }

    public function test_driver_who_is_on_the_road_on_a_day_off_can_be_booked(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, ['is_trip_active' => true, 'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_position_at' => now()]);
        $this->workEveryDay($driver->id, exceptOn: today()->dayOfWeek);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertCreated();
    }

    #[TestWith(['دير البلح', 'دير البلح', 'اخترت المحطة نفسها للركوب والنزول. اختر محطتين مختلفتين.'])]
    #[TestWith(['رفح', 'ميناء غزة', 'محطة «رفح» ليست على هذا الخط. اختر محطة من محطات الخط.'])]
    #[TestWith(['دير البلح', 'غزة', 'محطة «غزة» ليست على هذا الخط. اختر محطة من محطات الخط.'])]
    #[TestWith(['ميناء غزة', 'دير البلح', 'هذا الخط باتجاه واحد، ولا يعود من «ميناء غزة» إلى «دير البلح».'])]
    public function test_trip_that_can_not_happen_is_refused(string $from, string $to, string $why): void
    {
        $route = $this->createRoute($this->createDriver(), ['is_two_way' => false]);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => $from, 'dropoff_stop' => $to]);

        $response->assertUnprocessable()->assertJsonPath('error', $why);
        $this->assertSame(0, Booking::count());
    }

    public function test_way_back_can_be_booked_on_a_two_way_route(): void
    {
        $route = $this->createRoute($this->createDriver(), ['is_two_way' => true]);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => 'ميناء غزة', 'dropoff_stop' => 'دير البلح']);

        $response->assertCreated();
    }

    public function test_booking_without_stops_goes_from_the_first_to_the_last(): void
    {
        $route = $this->createRoute($this->createDriver());

        $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id])->assertCreated();

        $booking = Booking::sole();
        $this->assertSame(['دير البلح', 'ميناء غزة'], [$booking->pickup_stop, $booking->dropoff_stop]);
    }

    #[TestWith([14, 201])]
    #[TestWith([15, 422])]
    public function test_nobody_can_book_more_than_two_weeks_ahead(int $daysAhead, int $status): void
    {
        $route = $this->createRoute($this->createDriver());
        $this->workEveryDay($route->driver_id);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'travel_date' => today()->addDays($daysAhead)->toDateString()]);

        $response->assertStatus($status);
        if ($status === 422) {
            $response->assertJsonPath('message', 'يمكنك الحجز حتى 14 يوماً من اليوم. اختر يوماً أقرب.');
        }
        $this->assertSame($status === 201 ? 1 : 0, Booking::count());
    }

    #[TestWith(['confirmed'])]
    #[TestWith(['boarded'])]
    public function test_booking_the_same_trip_again_asks_first(string $status): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 7]));
        $rider = $this->createRider();
        $this->createBooking($rider, $route, ['seats' => 2, 'status' => $status]);
        $again = ['route_id' => $route->id, 'pickup_stop' => 'دير البلح', 'dropoff_stop' => 'ميناء غزة'];

        $question = $this->actingAs($rider)->postJson('/api/bookings', $again);
        $sure = $this->postJson('/api/bookings', [...$again, 'book_again' => true]);

        $question->assertConflict()
            ->assertJsonPath('already_booked', true)
            ->assertJsonPath('error', 'لديك حجز على هذه الرحلة في اليوم نفسه، وعدد مقاعده 2.');
        $sure->assertCreated();
        $this->assertSame(2, Booking::count());
    }

    public function test_other_trips_of_the_same_rider_ask_nothing(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 7]));
        $this->workEveryDay($route->driver_id);
        $rider = $this->createRider();
        $this->createBooking($rider, $route, ['status' => 'cancelled_by_driver']);
        $this->createBooking($this->createRider(), $route);
        $trip = ['route_id' => $route->id, 'pickup_stop' => 'دير البلح', 'dropoff_stop' => 'ميناء غزة'];

        $this->actingAs($rider)->postJson('/api/bookings', $trip)->assertCreated();
        $this->postJson('/api/bookings', [...$trip, 'pickup_stop' => 'ميناء غزة', 'dropoff_stop' => 'دير البلح'])->assertCreated();
        $this->postJson('/api/bookings', [...$trip, 'travel_date' => today()->addDay()->toDateString()])->assertCreated();
    }

    private function workEveryDay(int $driverId, ?int $exceptOn = null): void
    {
        foreach (range(0, 6) as $day) {
            DriverSchedule::create(['driver_id' => $driverId, 'day_of_week' => $day, 'is_day_off' => $day === $exceptOn, 'start_time' => '07:00', 'end_time' => '16:00']);
        }
    }
}
