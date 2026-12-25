<?php

namespace Tests\Feature;

use App\Models\DriverRoute;
use App\Models\DriverSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class TodaysRouteTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string FRIDAY = '2027-01-01 09:00';

    private const string SATURDAY = '2027-01-02 09:00';

    /**
     * @param  array<string, mixed>  $sent
     * @param  array<string, mixed>  $saved
     */
    #[TestWith(['/api/driver/route/status', ['status' => 'off_route'], ['status' => 'off_route']])]
    #[TestWith(['/api/driver/route/direction', ['direction' => 'return'], ['active_direction' => 'return']])]
    #[TestWith(['/api/driver/route/two-way', ['is_two_way' => false], ['is_two_way' => false]])]
    #[TestWith(['/api/driver/position', ['lat' => 31.4485, 'lng' => 34.3912, 'is_trip_active' => true], ['is_trip_active' => true, 'last_latitude' => 31.4485]])]
    public function test_driver_changes_the_route_planned_for_today_and_not_the_main_one(string $address, array $sent, array $saved): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, $mainRoute, $todaysRoute] = $this->driverWithPlanForToday();
        $before = $mainRoute->fresh()->getAttributes();

        $response = $this->actingAs($driver)->postJson($address, $sent);

        $response->assertOk();
        $this->assertSame($saved, $todaysRoute->fresh()->only(array_keys($saved)));
        $this->assertSame($before, $mainRoute->fresh()->getAttributes());
    }

    public function test_driver_sees_the_route_planned_for_today(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, , $todaysRoute] = $this->driverWithPlanForToday();

        $response = $this->actingAs($driver)->get('/driver');

        $response->assertOk()->assertViewHas('route', fn (DriverRoute $shown): bool => $shown->is($todaysRoute));
    }

    public function test_passenger_list_is_for_the_route_planned_for_that_day(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, , $todaysRoute] = $this->driverWithPlanForToday();
        $booking = $this->createBooking($this->createRider(), $todaysRoute);

        $response = $this->actingAs($driver)->getJson('/api/driver/manifest');

        $response->assertOk()
            ->assertJsonPath('route_id', $todaysRoute->id)
            ->assertJsonPath('manifest.0.id', $booking->id);
    }

    #[TestWith([5, 'true'])]
    #[TestWith([121, 'false'])]
    public function test_driver_page_goes_on_with_a_live_trip_until_it_was_silent_for_two_hours(int $minutesSilent, string $isLive): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver, $this->livePosition());
        $this->travel($minutesSilent)->minutes();

        $response = $this->actingAs($driver)->get('/driver');

        $response->assertOk()->assertSee("isTripActive: {$isLive}", false);
    }

    public function test_riders_see_the_route_planned_for_today_on_the_map(): void
    {
        $this->travelTo(self::SATURDAY);
        [, , $todaysRoute] = $this->driverWithPlanForToday();
        $todaysRoute->update($this->livePosition());

        $response = $this->getJson('/api/rides/map-pins');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('pins.0.route_name', $todaysRoute->name);
    }

    public function test_map_counts_only_the_seats_booked_for_today(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 7]), $this->livePosition());
        $rider = $this->createRider();
        $this->createBooking($rider, $route, ['seats' => 2]);
        $this->createBooking($rider, $route, ['seats' => 4, 'travel_date' => today()->addDays(20)]);

        $response = $this->getJson('/api/rides/map-pins');

        $response->assertOk()->assertJsonPath('pins.0.free_seats', 5);
    }

    #[TestWith([self::FRIDAY, 0])]
    #[TestWith([self::SATURDAY, 1])]
    public function test_riders_do_not_find_a_driver_on_friday_until_the_driver_plans_it(string $today, int $found): void
    {
        $this->travelTo($today);
        $this->createRoute($this->createDriver());

        $this->getJson('/api/rides/active-vehicles')->assertOk()->assertJsonPath('count', $found);
        $this->getJson('/api/rides/active-vehicles?date='.today()->addWeek()->toDateString())->assertOk()->assertJsonPath('count', $found);
    }

    public function test_riders_find_a_driver_who_planned_to_work_on_friday(): void
    {
        $this->travelTo(self::FRIDAY);
        $driver = $this->createDriver();
        $this->plan($driver, $this->createRoute($driver));

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertOk()->assertJsonPath('count', 1);
    }

    public function test_starting_a_trip_on_a_day_off_shows_the_vehicle_in_the_list_and_on_the_map(): void
    {
        $this->travelTo(self::FRIDAY);
        $this->createRoute($this->createDriver(), $this->livePosition());

        $this->getJson('/api/rides/active-vehicles')->assertOk()->assertJsonPath('count', 1);
        $this->getJson('/api/rides/map-pins')->assertOk()->assertJsonPath('count', 1);
        $this->getJson('/api/rides/active-vehicles?date='.today()->addWeek()->toDateString())->assertOk()->assertJsonPath('count', 0);
    }

    public function test_changing_todays_plan_ends_the_trip_on_the_old_route(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, $mainRoute, $todaysRoute] = $this->driverWithPlanForToday();
        $todaysRoute->update($this->livePosition());

        $response = $this->actingAs($driver)->postJson('/api/driver/schedules', [
            'schedules' => [['day_of_week' => today()->dayOfWeek, 'route_id' => $mainRoute->id]],
        ]);

        $response->assertOk();
        $this->assertFalse($todaysRoute->fresh()->is_trip_active);
        $this->assertNull($todaysRoute->fresh()->last_latitude);
    }

    public function test_changing_the_main_route_keeps_the_trip_on_the_route_planned_for_today(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, , $todaysRoute] = $this->driverWithPlanForToday();
        $todaysRoute->update($this->livePosition());
        $thirdRoute = $this->createRoute($driver, ['is_active' => false]);

        $response = $this->actingAs($driver)->postJson("/api/driver/routes/{$thirdRoute->id}/primary");

        $response->assertOk();
        $this->assertTrue($todaysRoute->fresh()->is_trip_active);
    }

    public function test_a_position_sent_after_the_day_changed_ends_the_trip_on_yesterdays_route(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, , $yesterdaysRoute] = $this->driverWithPlanForToday();
        $yesterdaysRoute->update($this->livePosition());
        $this->travelTo(Carbon::parse(self::SATURDAY)->addDay());

        $response = $this->actingAs($driver)->postJson('/api/driver/position', ['lat' => 31.4485, 'lng' => 34.3912, 'is_trip_active' => true]);

        $response->assertOk()->assertJsonPath('route_id', $driver->driverRoute->id);
        $this->assertFalse($yesterdaysRoute->fresh()->is_trip_active);
    }

    public function test_a_new_route_does_not_become_a_second_main_route(): void
    {
        $driver = $this->createDriver();
        $first = $this->saveNewRoute($driver, 'خط الصباح');

        $second = $this->saveNewRoute($driver, 'خط المساء');

        $this->assertTrue($first->is_active);
        $this->assertFalse($second->is_active);
    }

    public function test_deleting_the_main_route_makes_another_one_the_main_route(): void
    {
        $driver = $this->createDriver();
        $main = $this->createRoute($driver);
        $other = $this->createRoute($driver, ['is_active' => false]);

        $response = $this->actingAs($driver)->deleteJson("/api/driver/routes/{$main->id}");

        $response->assertOk();
        $this->assertTrue($other->fresh()->is_active);
    }

    public function test_migration_leaves_every_driver_with_one_main_route(): void
    {
        $withTwo = $this->createDriver();
        $first = $this->createRoute($withTwo);
        $second = $this->createRoute($withTwo);
        $withNone = User::factory()->create(['role' => 'driver']);
        $only = $this->createRoute($withNone, ['is_active' => false]);

        (require database_path('migrations/2026_12_25_160000_keep_one_main_route_per_driver.php'))->up();

        $this->assertTrue($first->fresh()->is_active);
        $this->assertFalse($second->fresh()->is_active);
        $this->assertTrue($only->fresh()->is_active);
    }

    public function test_driver_cannot_edit_the_profile_while_a_passenger_is_on_todays_route(): void
    {
        $this->travelTo(self::SATURDAY);
        [$driver, , $todaysRoute] = $this->driverWithPlanForToday();
        $this->createBooking($this->createRider(), $todaysRoute, ['status' => 'boarded']);

        $response = $this->actingAs($driver)->postJson('/profile', ['name' => 'اسم جديد', 'phone' => '0599000009']);

        $this->assertNotSame('اسم جديد', $driver->fresh()->name);
        $response->assertUnprocessable();
    }

    /**
     * A driver whose plan for today is not their main route.
     *
     * @return array{0: User, 1: DriverRoute, 2: DriverRoute}
     */
    private function driverWithPlanForToday(): array
    {
        $driver = $this->createDriver();
        $mainRoute = $this->createRoute($driver);
        $todaysRoute = $this->createRoute($driver, ['name' => 'خط اليوم', 'is_active' => false]);
        $this->plan($driver, $todaysRoute);

        return [$driver, $mainRoute, $todaysRoute];
    }

    private function plan(User $driver, DriverRoute $route): void
    {
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => today()->dayOfWeek, 'route_id' => $route->id]);
    }

    private function saveNewRoute(User $driver, string $name): DriverRoute
    {
        $this->actingAs($driver->fresh())->postJson('/api/driver/route', [
            'new_route' => true,
            'name' => $name,
            'first_trip_time' => '07:00',
            'stops' => [
                ['order' => 1, 'id' => 'gaza_seaport', 'name' => 'ميناء غزة'],
                ['order' => 2, 'id' => 'khan_younis_bani_suheila', 'name' => 'دوار بني سهيلا'],
            ],
        ])->assertOk();

        return DriverRoute::where('name', $name)->sole();
    }

    /**
     * @return array<string, mixed>
     */
    private function livePosition(): array
    {
        return [
            'is_trip_active' => true,
            'last_latitude' => 31.4485,
            'last_longitude' => 34.3912,
            'last_landmark' => 'دوار النصيرات',
            'last_position_at' => now(),
        ];
    }
}
