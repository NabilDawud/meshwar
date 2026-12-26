<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverSchedule;
use App\Models\User;
use App\Services\GazaTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class WorkingHoursTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_riders_see_no_end_of_the_day_that_the_driver_never_saved(): void
    {
        $this->createRoute($this->createDriver(), ['first_trip_time' => '06:45']);

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertOk()
            ->assertJsonPath('vehicles.0.operating_window', ['start_time' => '06:45', 'end_time' => null]);
    }

    public function test_a_day_saved_without_hours_has_no_made_up_ones(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, ['first_trip_time' => '06:45']);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', ['schedules' => [['day_of_week' => 6, 'route_id' => $route->id]]]);

        $response->assertOk();
        $this->assertNull(DriverSchedule::sole()->end_time);
        $this->getJson('/api/rides/active-vehicles')
            ->assertJsonPath('vehicles.0.operating_window', ['start_time' => '06:45', 'end_time' => null]);
    }

    public function test_riders_see_the_hours_the_driver_saved(): void
    {
        $this->planToday($this->createDriver(), '08:00', '15:00');

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertOk()
            ->assertJsonPath('vehicles.0.operating_window', ['start_time' => '08:00', 'end_time' => '15:00']);
    }

    public function test_the_weekly_plan_leaves_hours_empty_until_the_driver_types_them(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver, ['first_trip_time' => '06:45']);

        $response = $this->actingAs($driver)->getJson('/api/driver/schedules');

        $response->assertOk()
            ->assertJsonPath('schedules.0.start_time', '06:45')
            ->assertJsonPath('schedules.0.end_time', null);
        $this->actingAs($driver)->get('/driver')->assertOk()->assertDontSee('16:00');
    }

    /**
     * The clock is Gaza's: 13:00 on the server is 15:00 there.
     */
    #[TestWith(['2027-01-02 13:00', '15:00', true])]
    #[TestWith(['2027-01-02 13:01', '15:00', false])]
    #[TestWith(['2027-01-02 07:31', '9:30', false])]
    #[TestWith(['2027-01-02 07:29', '9:30', true])]
    public function test_a_vehicle_is_offered_for_today_until_its_last_trip_has_left(string $now, string $lastTrip, bool $isOffered): void
    {
        $this->travelTo($now);
        $driver = $this->createDriver();
        $this->planToday($driver, '7:00', $lastTrip);

        $list = $this->getJson('/api/rides/active-vehicles');
        $booking = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $driver->driverRoute->id]);

        $list->assertOk()->assertJsonPath('count', $isOffered ? 1 : 0);
        $booking->assertStatus($isOffered ? 201 : 422);
        $this->assertSame($isOffered ? 1 : 0, Booking::count());
    }

    public function test_after_the_last_trip_riders_read_why_and_can_book_another_day(): void
    {
        $this->travelTo('2027-01-02 20:00');
        $driver = $this->createDriver();
        $this->planToday($driver, '07:00', '15:00');
        $rider = $this->createRider();

        $today = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $driver->driverRoute->id]);
        $tomorrow = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $driver->driverRoute->id, 'travel_date' => '2027-01-03']);
        $sameDayNextWeek = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $driver->driverRoute->id, 'travel_date' => '2027-01-09']);

        $today->assertUnprocessable()->assertJsonPath('error', 'انطلقت آخر رحلة لهذا السائق اليوم (الساعة 15:00). اختر يوماً آخر أو مركبة أخرى.');
        $tomorrow->assertCreated();
        $sameDayNextWeek->assertCreated();
        $this->getJson('/api/rides/active-vehicles?date=2027-01-03')->assertJsonPath('count', 1);
    }

    public function test_a_vehicle_still_on_its_last_trip_stays_on_the_map_and_takes_bookings(): void
    {
        $this->travelTo('2027-01-02 20:00');
        $driver = $this->createDriver();
        $this->planToday($driver, '07:00', '15:00');
        $driver->driverRoute->update(['is_trip_active' => true, 'last_latitude' => 31.4485, 'last_longitude' => 34.3912, 'last_position_at' => now()]);

        $this->getJson('/api/rides/map-pins')->assertJsonPath('count', 1);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('count', 1);
        $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $driver->driverRoute->id])->assertCreated();
    }

    #[TestWith([null])]
    #[TestWith(['02:00'])]
    public function test_a_vehicle_is_offered_until_midnight_when_its_last_trip_is_unknown_or_leaves_after_midnight(?string $lastTrip): void
    {
        $this->travelTo('2027-01-02 21:50');
        $this->planToday($this->createDriver(), '18:00', $lastTrip);

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertOk()->assertJsonPath('count', 1);
    }

    #[TestWith(['06:00', 0])]
    #[TestWith(['06:45', 1])]
    #[TestWith(['23:00', 1])]
    public function test_search_by_time_keeps_a_vehicle_whose_last_trip_is_unknown(string $time, int $found): void
    {
        $this->createRoute($this->createDriver(), ['first_trip_time' => '06:45']);

        $response = $this->getJson("/api/rides/active-vehicles?time={$time}");

        $response->assertOk()->assertJsonPath('count', $found);
    }

    public function test_driver_is_asked_about_hours_that_end_before_they_start(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $plan = ['schedules' => [['day_of_week' => 6, 'route_id' => $driver->driverRoute->id, 'start_time' => '18:00', 'end_time' => '06:00']]];

        $question = $this->actingAs($driver)->postJson('/api/driver/schedules', $plan);

        $question->assertConflict()->assertJsonPath('needs_confirmation', true);
        $this->assertStringContainsString('السبت', $question->json('error'));
        $this->assertSame(0, DriverSchedule::count());

        $this->actingAs($driver)->postJson('/api/driver/schedules', [...$plan, 'confirmed' => true])->assertOk();
        $this->assertSame(['18:00', '06:00'], [DriverSchedule::sole()->start_time, DriverSchedule::sole()->end_time]);

        $this->actingAs($driver)->postJson('/api/driver/schedules', $plan)->assertOk();
    }

    public function test_hours_of_a_day_off_are_not_asked_about(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', [
            'schedules' => [['day_of_week' => 5, 'start_time' => '18:00', 'end_time' => '06:00', 'is_day_off' => true]],
        ]);

        $response->assertOk();
    }

    private function planToday(User $driver, string $firstTrip, ?string $lastTrip): void
    {
        $route = $this->createRoute($driver);

        DriverSchedule::create([
            'driver_id' => $driver->id,
            'day_of_week' => GazaTime::today()->dayOfWeek,
            'route_id' => $route->id,
            'start_time' => $firstTrip,
            'end_time' => $lastTrip,
        ]);
    }
}
