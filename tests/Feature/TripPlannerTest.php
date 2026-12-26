<?php

namespace Tests\Feature;

use App\Models\DriverSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class TripPlannerTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string BALAH = 'دير البلح';

    private const string NUSEIRAT = 'دوار النصيرات';

    private const string PORT = 'ميناء غزة';

    private const string SARAYA = 'مفترق السرايا';

    private const string TOMORROW = '2027-01-03';

    public function test_two_way_route_is_found_in_both_directions_for_the_same_fare(): void
    {
        $this->createRoute($this->createDriver());

        $there = $this->plan(self::BALAH, self::PORT);
        $back = $this->plan(self::PORT, self::BALAH);

        $there->assertJsonPath('itineraries.0.total_fare_ils', 12)
            ->assertJsonPath('itineraries.0.stops.*.name', [self::BALAH, self::NUSEIRAT, self::PORT]);
        $back->assertJsonPath('itineraries.0.total_fare_ils', 12)
            ->assertJsonPath('itineraries.0.from_stop', self::PORT)
            ->assertJsonPath('itineraries.0.to_stop', self::BALAH)
            ->assertJsonPath('itineraries.0.stops.*.name', [self::PORT, self::NUSEIRAT, self::BALAH]);
    }

    public function test_one_way_route_has_no_way_back(): void
    {
        $this->createRoute($this->createDriver(), ['is_two_way' => false]);

        $there = $this->plan(self::BALAH, self::PORT);
        $back = $this->plan(self::PORT, self::BALAH);

        $there->assertJsonPath('found', true);
        $back->assertJsonPath('found', false);
    }

    public function test_change_of_vehicle_works_in_both_directions(): void
    {
        $this->coastAndCity();

        $there = $this->plan(self::BALAH, self::SARAYA);
        $back = $this->plan(self::SARAYA, self::BALAH);

        $there->assertJsonCount(1, 'itineraries')
            ->assertJsonPath('itineraries.0.transfer_junction', self::PORT)
            ->assertJsonPath('itineraries.0.total_fare_ils', 15)
            ->assertJsonPath('itineraries.0.leg_2.stops.*.name', [self::PORT, self::SARAYA]);
        $back->assertJsonCount(1, 'itineraries')
            ->assertJsonPath('itineraries.0.transfer_junction', self::PORT)
            ->assertJsonPath('itineraries.0.total_fare_ils', 15)
            ->assertJsonPath('itineraries.0.leg_1.stops.*.name', [self::SARAYA, self::PORT])
            ->assertJsonPath('itineraries.0.leg_2.stops.*.name', [self::PORT, self::NUSEIRAT, self::BALAH]);
    }

    public function test_nobody_is_told_to_change_when_one_vehicle_goes_all_the_way(): void
    {
        $this->createRoute($this->createDriver());
        $this->createRoute($this->createDriver());

        $response = $this->plan(self::BALAH, self::PORT);

        $response->assertJsonPath('itineraries.*.transfers', [0, 0]);
    }

    /**
     * The second vehicle only drives a part of the way, at its start or at its end.
     */
    #[TestWith([[self::BALAH, self::NUSEIRAT]])]
    #[TestWith([[self::NUSEIRAT, self::PORT]])]
    public function test_a_shorter_route_beside_a_direct_one_adds_no_change(array $names): void
    {
        $this->createRoute($this->createDriver());
        $this->createRoute($this->createDriver(), ['stops' => [['name' => $names[0], 'fare_ils' => 0], ['name' => $names[1], 'fare_ils' => 5]]]);

        $response = $this->plan(self::BALAH, self::PORT);

        $response->assertJsonPath('itineraries.*.transfers', [0]);
    }

    public function test_change_is_where_the_whole_trip_passes_the_fewest_stops(): void
    {
        $this->createRoute($this->createDriver());
        $this->createRoute($this->createDriver(), ['stops' => [
            ['name' => self::NUSEIRAT, 'fare_ils' => 0],
            ['name' => 'مفترق أول', 'fare_ils' => 1],
            ['name' => 'مفترق ثانٍ', 'fare_ils' => 1],
            ['name' => self::PORT, 'fare_ils' => 1],
            ['name' => self::SARAYA, 'fare_ils' => 1],
        ]]);

        $response = $this->plan(self::BALAH, self::SARAYA);

        $response->assertJsonPath('itineraries.*.transfer_junction', [self::PORT]);
    }

    public function test_vehicles_only_change_at_the_very_same_stop(): void
    {
        $this->createRoute($this->createDriver());
        $this->createRoute($this->createDriver(), ['stops' => [
            ['order' => 1, 'name' => 'ميناء غزة القديم', 'fare_ils' => 0],
            ['order' => 2, 'name' => self::SARAYA, 'fare_ils' => 3],
        ]]);

        $response = $this->plan(self::BALAH, self::SARAYA);

        $response->assertJsonPath('found', false);
    }

    public function test_vehicle_in_maintenance_is_never_offered(): void
    {
        $this->createRoute($this->createDriver(['status' => 'maintenance']));

        $response = $this->plan(self::BALAH, self::PORT);

        $response->assertJsonPath('found', false);
        $this->getJson('/api/routes/graph')->assertJsonPath('routes', []);
    }

    /**
     * 1 is on the road from 07:00 to 15:00, 2 drives at night, 3 never said when the last trip leaves, 4 is in
     * maintenance, 5 is off today, 6 has Sunday off, and 7 only goes one way.
     *
     * @param  list<int>  $expected
     */
    #[TestWith(['2027-01-02', '', false, [1, 2, 3, 6, 7]])]
    #[TestWith(['2027-01-02', '14:00', false, [1, 3, 6, 7]])]
    #[TestWith(['2027-01-02', '14:00', true, [1, 3, 6]])]
    #[TestWith(['2027-01-02', '22:30', false, [2, 3, 6, 7]])]
    #[TestWith(['2027-01-02', '05:00', false, []])]
    #[TestWith(['2027-01-03', '10:00', false, [1, 3, 5, 7]])]
    #[TestWith(['2027-01-03', '02:00', false, [2]])]
    #[TestWith(['2027-01-08', '', false, []])]
    public function test_planner_offers_the_same_vehicles_as_the_vehicle_search(string $date, string $time, bool $isWayBack, array $expected): void
    {
        $drivers = $this->sevenDrivers();
        [$from, $to] = $isWayBack ? [self::PORT, self::BALAH] : [self::BALAH, self::PORT];

        $planned = $this->plan($from, $to, ['date' => $date, 'time' => $time])->collect('itineraries')->pluck('route_id');
        $listed = $this->getJson('/api/rides/active-vehicles?'.http_build_query(['from' => $from, 'to' => $to, 'date' => $date, 'time' => $time]))->collect('vehicles')->pluck('route_id');

        $routes = collect($expected)->map(fn (int $number): int => $drivers[$number - 1]->driverRoute->id)->all();
        $this->assertSame($routes, $planned->sort()->values()->all());
        $this->assertSame($routes, $listed->sort()->values()->all());
    }

    public function test_planner_follows_the_route_and_the_hours_of_the_weekly_plan(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $other = $this->createRoute($driver, ['name' => 'خط الأحد', 'is_active' => false]);
        $this->planDay($driver, 0, ['route_id' => $other->id, 'start_time' => '9:00', 'end_time' => '15:00']);

        $response = $this->plan(self::BALAH, self::PORT, ['date' => self::TOMORROW]);

        $response->assertJsonCount(1, 'itineraries')
            ->assertJsonPath('itineraries.0.route_id', $other->id)
            ->assertJsonPath('itineraries.0.departure_time', '09:00')
            ->assertJsonPath('itineraries.0.last_trip_time', '15:00');
    }

    public function test_last_trip_that_the_driver_never_saved_stays_unknown(): void
    {
        $this->createRoute($this->createDriver());

        $response = $this->plan(self::BALAH, self::PORT);

        $response->assertJsonPath('itineraries.0.departure_time', '07:00')
            ->assertJsonPath('itineraries.0.last_trip_time', null);
    }

    public function test_wait_between_two_vehicles_is_never_guessed(): void
    {
        $this->coastAndCity();

        $response = $this->plan(self::BALAH, self::SARAYA);

        $response->assertJsonPath('itineraries.0.transfer_wait_arabic', 'مدة الانتظار غير معروفة')
            ->assertJsonMissingPath('itineraries.0.transfer_wait_minutes');
        $this->assertStringNotContainsString('15', $response->json('ai_advice.tip'));
    }

    /**
     * The first vehicle runs from 07:00 to 12:00.
     */
    #[TestWith(['12:00', '20:00', true])]
    #[TestWith(['12:01', '20:00', false])]
    #[TestWith(['05:00', '06:59', false])]
    #[TestWith(['05:00', '07:00', true])]
    #[TestWith(['06:00', null, true])]
    #[TestWith(['15:00', null, false])]
    public function test_change_needs_two_vehicles_that_run_at_the_same_time(string $start, ?string $end, bool $isFound): void
    {
        [$coast, $city] = $this->coastAndCity();
        $this->planDay($coast, 0, ['start_time' => '07:00', 'end_time' => '12:00']);
        $this->planDay($city, 0, ['start_time' => $start, 'end_time' => $end]);

        $response = $this->plan(self::BALAH, self::SARAYA, ['date' => self::TOMORROW]);

        $response->assertJsonPath('found', $isFound);
    }

    public function test_missing_vehicle_details_are_left_empty(): void
    {
        $this->createRoute($this->createDriver(['license_plate' => null]));

        $vehicle = $this->plan(self::BALAH, self::PORT)->json('itineraries.0.vehicle');

        $this->assertNull($vehicle['license_plate']);
        $this->assertNull($vehicle['photo']);
        $this->assertSame(7, $vehicle['seat_count']);
    }

    public function test_live_position_belongs_to_today_only(): void
    {
        $this->createRoute($this->createDriver(), [
            'is_trip_active' => true, 'last_latitude' => 31.4485, 'last_longitude' => 34.3912, 'last_landmark' => self::NUSEIRAT, 'last_position_at' => now(),
        ]);

        $today = $this->plan(self::BALAH, self::PORT);
        $tomorrow = $this->plan(self::BALAH, self::PORT, ['date' => self::TOMORROW]);

        $today->assertJsonPath('itineraries.0.vehicle.last_landmark', self::NUSEIRAT);
        $tomorrow->assertJsonPath('itineraries.0.vehicle.last_landmark', null)
            ->assertJsonPath('itineraries.0.vehicle.is_trip_active', false);
    }

    public function test_unknown_fare_does_not_count_as_the_cheapest(): void
    {
        $this->createRoute($this->createDriver(), ['name' => 'بلا أجرة', 'stops' => [['name' => self::BALAH], ['name' => self::PORT]]]);
        $this->createRoute($this->createDriver(), ['name' => 'بأجرة']);

        $response = $this->plan(self::BALAH, self::PORT);

        $response->assertJsonPath('itineraries.*.route_name', ['بأجرة', 'بلا أجرة']);
    }

    #[TestWith([['date' => '2027-01-01'], 'مضى هذا اليوم. اختر اليوم أو يوماً بعده.'])]
    #[TestWith([['date' => '2027-01-17'], 'يمكنك التخطيط حتى 14 يوماً من اليوم. اختر يوماً أقرب.'])]
    #[TestWith([['date' => 'غداً'], 'اختر يوماً صحيحاً.'])]
    #[TestWith([['time' => '25:00'], 'اختر وقتاً صحيحاً، مثل 14:30.'])]
    public function test_planner_says_what_is_wrong_with_a_day_or_a_time(array $when, string $reason): void
    {
        $response = $this->getJson('/api/rides/plan?'.http_build_query(['from' => self::BALAH, 'to' => self::PORT, ...$when]));

        $response->assertUnprocessable()->assertJsonPath('message', $reason);
    }

    public function test_page_lets_people_choose_a_day_and_a_time(): void
    {
        $page = $this->get('/plan');

        $page->assertOk()
            ->assertSeeInOrder(['type="date"', 'type="time"'], escape: false)
            ->assertSeeInOrder(['2027-01-02', '2027-01-16', '].map(days => gazaDay(days))'], escape: false);
        $this->get('/offline/plan')->assertOk()->assertSee('type="date"', escape: false)->assertDontSee('2027-01-02');
    }

    public function test_phone_gets_the_hours_of_every_day_of_the_week(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $sunday = $this->createRoute($driver, ['name' => 'خط الأحد', 'is_active' => false, 'is_two_way' => false]);
        $this->planDay($driver, 0, ['route_id' => $sunday->id, 'start_time' => '09:00', 'end_time' => '15:00']);
        $this->planDay($driver, 1, ['is_day_off' => true]);

        $graph = $this->getJson('/api/routes/graph');

        $usual = ['07:00', null];
        $graph->assertJsonPath('day', '2027-01-02')
            ->assertJsonPath('routes.*.id', [$route->id, $sunday->id])
            ->assertJsonPath('routes.0.is_two_way', true)
            ->assertJsonPath('routes.0.today', $usual)
            ->assertJsonPath('routes.0.week', [null, null, $usual, $usual, $usual, null, $usual])
            ->assertJsonPath('routes.1.is_two_way', false)
            ->assertJsonPath('routes.1.today', null)
            ->assertJsonPath('routes.1.week', [['09:00', '15:00'], null, null, null, null, null, null]);
    }

    public function test_phone_knows_that_a_driver_is_off_today_and_back_next_week(): void
    {
        $this->createRoute($this->createDriver(), ['status' => 'skip_work']);

        $graph = $this->getJson('/api/routes/graph');

        $graph->assertJsonPath('routes.0.today', null)
            ->assertJsonPath('routes.0.week.6', ['07:00', null]);
    }

    public function test_phone_gets_a_live_trip_on_a_weekly_day_off_for_today_only(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver, ['is_trip_active' => true, 'last_latitude' => 31.4485, 'last_longitude' => 34.3912, 'last_position_at' => now()]);
        foreach (range(0, 6) as $dayOfWeek) {
            $this->planDay($driver, $dayOfWeek, ['is_day_off' => true]);
        }

        $graph = $this->getJson('/api/routes/graph');

        $graph->assertJsonPath('routes.0.today', ['07:00', null])
            ->assertJsonPath('routes.0.week', array_fill(0, 7, null));
    }

    public function test_phone_gets_no_route_whose_stops_are_closed(): void
    {
        $this->createRoute($this->createDriver(), ['stops' => [
            ['id' => 'gaza_seaport', 'name' => 'ميناء غزة - شارع الرشيد', 'fare_ils' => 0],
            ['id' => 'gaza_al_nabulsi', 'name' => 'دوار النابلسي - شارع الرشيد', 'fare_ils' => 3],
        ]]);
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->getJson('/api/routes/graph')->assertOk()->assertJsonPath('routes', []);
    }

    /**
     * @param  array<string, string>  $when
     */
    private function plan(string $from, string $to, array $when = []): TestResponse
    {
        return $this->getJson('/api/rides/plan?'.http_build_query(['from' => $from, 'to' => $to, ...$when]))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function planDay(User $driver, int $dayOfWeek, array $plan): void
    {
        DriverSchedule::create(['driver_id' => $driver->id, 'day_of_week' => $dayOfWeek, ...$plan]);
    }

    /**
     * Two drivers whose routes only meet at the port.
     *
     * @return array{0: User, 1: User}
     */
    private function coastAndCity(): array
    {
        $drivers = [$this->createDriver(), $this->createDriver()];
        $this->createRoute($drivers[0]);
        $this->createRoute($drivers[1], ['name' => 'خط المدينة', 'stops' => [
            ['order' => 1, 'name' => self::PORT, 'fare_ils' => 0],
            ['order' => 2, 'name' => self::SARAYA, 'fare_ils' => 3],
        ]]);

        return $drivers;
    }

    /**
     * @return list<User>
     */
    private function sevenDrivers(): array
    {
        $drivers = [];

        foreach ([[], [], [], ['status' => 'maintenance'], [], [], []] as $index => $vehicle) {
            $drivers[] = $driver = $this->createDriver($vehicle);
            $this->createRoute($driver, match ($index) {
                4 => ['status' => 'skip_work'],
                6 => ['is_two_way' => false],
                default => [],
            });
        }

        $this->planDay($drivers[0], 6, ['start_time' => '07:00', 'end_time' => '15:00']);
        $this->planDay($drivers[1], 6, ['start_time' => '20:00', 'end_time' => '04:00']);
        $this->planDay($drivers[1], 0, ['start_time' => '20:00', 'end_time' => '04:00']);
        $this->planDay($drivers[5], 0, ['is_day_off' => true]);

        return $drivers;
    }
}
