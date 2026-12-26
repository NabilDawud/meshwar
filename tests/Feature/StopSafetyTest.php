<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\StopStatus;
use App\Services\GazetteerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class StopSafetyTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string PORT = 'ميناء غزة - شارع الرشيد';

    private const string NABULSI = 'دوار النابلسي - شارع الرشيد';

    private const string BEACH = 'بحر دير البلح - شارع الرشيد';

    private const string WHY_CLOSED = 'أوقفنا محطة «'.self::PORT.'» لأن الخريطة تضعها داخل منطقة عسكرية خطرة.';

    private const string PORT_IS_CLOSED = self::WHY_CLOSED.' اختر محطة أخرى.';

    private const string ROUTE_IS_HIDDEN = 'مسارك مخفي عن الركاب';

    private const string DRIVER_NOTICE = 'محطات أوقفناها في مسارك';

    private const string NEAR_DANGER = 'قريبة من منطقة عسكرية خطرة';

    private const string KHAN_YOUNIS = 'شارع جلال - وسط خان يونس';

    private const string BANI_SUHEILA = 'دوار بني سهيلا';

    private const string NETZARIM = 'مفترق الشهداء (نتساريم)';

    public function test_stop_list_leaves_out_closed_stops_and_marks_those_near_danger(): void
    {
        $this->markStops(['gaza_seaport' => 'closed', 'gaza_al_nabulsi' => 'warning']);

        $stops = $this->getJson('/api/gazetteer')->assertOk()->collect('landmarks')->keyBy('id');

        $this->assertFalse($stops->has('gaza_seaport'));
        $this->assertSame('warning', $stops['gaza_al_nabulsi']['status']);
        $this->assertArrayNotHasKey('status', $stops['deir_al_balah_beach']);
    }

    /**
     * @param  array<string, string>  $stop
     */
    #[TestWith([['id' => 'gaza_seaport', 'name' => 'اسم آخر']])]
    #[TestWith([['name' => self::PORT]])]
    public function test_route_with_a_closed_stop_is_not_saved(array $stop): void
    {
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($this->createDriver())->postJson('/api/driver/route', [
            'name' => 'خط الساحل',
            'first_trip_time' => '07:00',
            'stops' => [['order' => 1, ...$stop], ['order' => 2, 'id' => 'gaza_al_nabulsi', 'name' => self::NABULSI]],
        ])->assertUnprocessable()->assertJsonPath('message', self::PORT_IS_CLOSED);

        $this->assertSame(0, DriverRoute::count());
    }

    public function test_closed_stop_disappears_from_saved_routes(): void
    {
        $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->getJson('/api/rides/active-vehicles')->assertOk()
            ->assertJsonPath('vehicles.0.stops.*.name', [self::NABULSI, self::BEACH])
            ->assertJsonPath('vehicles.0.start_point', self::NABULSI)
            ->assertJsonPath('vehicles.0.segment_fare_ils', 7);
        $this->getJson('/api/routes/graph')->assertOk()
            ->assertJsonPath('routes.0.stops.*.name', [self::NABULSI, self::BEACH]);
        $this->plan(self::NABULSI, self::BEACH)->assertJsonPath('found', true);
    }

    public function test_closed_stop_comes_back_to_saved_routes_when_it_opens_again(): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);
        $route->fresh()->update(['status' => 'temporary_route', 'first_trip_time' => '08:00']);

        $this->markStops([]);

        $this->assertSame([self::PORT, self::NABULSI, self::BEACH], array_column($route->fresh()->stops, 'name'));
        $this->assertSame(self::PORT, $route->fresh()->start_point);
    }

    public function test_route_with_only_one_open_stop_is_hidden_from_riders(): void
    {
        $this->coastRoute()->update([
            'is_trip_active' => true,
            'last_latitude' => 31.412,
            'last_longitude' => 34.341,
            'last_position_at' => now(),
        ]);
        $this->markStops(['gaza_seaport' => 'closed', 'gaza_al_nabulsi' => 'closed']);

        $this->getJson('/api/rides/active-vehicles')->assertOk()->assertJsonCount(0, 'vehicles');
        $this->getJson('/api/rides/map-pins')->assertOk()->assertJsonCount(0, 'pins');
    }

    #[TestWith([self::PORT, self::BEACH])]
    #[TestWith([self::BEACH, self::PORT])]
    public function test_booking_from_or_to_a_closed_stop_is_refused(string $from, string $to): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($this->createRider())
            ->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => $from, 'dropoff_stop' => $to])
            ->assertUnprocessable()
            ->assertJsonPath('error', self::PORT_IS_CLOSED);

        $this->assertSame(0, Booking::count());
    }

    public function test_booking_without_a_pickup_stop_starts_at_the_first_open_stop(): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($this->createRider())
            ->postJson('/api/bookings', ['route_id' => $route->id, 'dropoff_stop' => self::BEACH])
            ->assertCreated();

        $booking = Booking::sole();
        $this->assertSame(self::NABULSI, $booking->pickup_stop);
        $this->assertSame('7.00', $booking->fare_ils);
    }

    public function test_booking_without_a_pickup_stop_costs_the_way_from_the_first_stop(): void
    {
        $route = $this->coastRoute();
        $route->update(['start_point' => 'دير البلح']);

        $this->actingAs($this->createRider())
            ->postJson('/api/bookings', ['route_id' => $route->id, 'dropoff_stop' => self::BEACH])
            ->assertCreated();

        $this->assertSame('12.00', Booking::sole()->fare_ils);
    }

    #[TestWith(['confirmed', self::WHY_CLOSED])]
    #[TestWith(['boarded', self::WHY_CLOSED])]
    #[TestWith(['completed', null])]
    public function test_rider_is_told_when_a_stop_of_a_booked_trip_closes(string $status, ?string $reason): void
    {
        $rider = $this->createRider();
        $this->createBooking($rider, $this->coastRoute(), ['status' => $status, 'pickup_stop' => self::PORT, 'dropoff_stop' => self::BEACH]);
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($rider)->getJson('/api/rider/bookings')->assertOk()
            ->assertJsonCount(1, 'bookings')
            ->assertJsonPath('bookings.0.closed_stop_reason', $reason);
    }

    #[TestWith(['confirmed', self::WHY_CLOSED])]
    #[TestWith(['boarded', self::WHY_CLOSED])]
    #[TestWith(['completed', null])]
    public function test_driver_is_told_when_a_stop_of_a_booked_trip_closes(string $status, ?string $reason): void
    {
        $route = $this->coastRoute();
        $this->createBooking($this->createRider(), $route, ['status' => $status, 'pickup_stop' => self::BEACH, 'dropoff_stop' => self::PORT]);
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($route->driver)->getJson('/api/driver/manifest')->assertOk()
            ->assertJsonCount(1, 'manifest')
            ->assertJsonPath('manifest.0.closed_stop_reason', $reason);
    }

    #[TestWith([self::PORT, self::BEACH])]
    #[TestWith([self::BEACH, self::PORT])]
    public function test_planner_says_that_a_stop_is_closed(string $from, string $to): void
    {
        $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->plan($from, $to)
            ->assertJsonPath('found', false)
            ->assertJsonPath('message', self::PORT_IS_CLOSED)
            ->assertJsonPath('itineraries', []);
    }

    public function test_stops_near_danger_stay_in_use_and_are_marked_everywhere(): void
    {
        $this->coastRoute();
        $this->markStops(['gaza_al_nabulsi' => 'warning']);

        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.stops.1.status', 'warning');
        $this->getJson('/api/routes/graph')->assertJsonPath('routes.0.stops.1.status', 'warning');
        $this->plan(self::PORT, self::BEACH)->assertJsonPath('found', true)
            ->assertJsonPath('itineraries.0.stops.1.status', 'warning')
            ->assertJsonMissingPath('itineraries.0.stops.0.status');
    }

    #[TestWith(['driver.dashboard'])]
    #[TestWith(['driver.route'])]
    public function test_driver_is_told_which_stops_were_closed(string $page): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $this->actingAs($route->driver)->get(route($page))->assertOk()
            ->assertSeeInOrder([self::DRIVER_NOTICE, self::PORT])
            ->assertDontSee(self::ROUTE_IS_HIDDEN);
    }

    public function test_driver_is_told_that_a_route_with_one_open_stop_is_hidden(): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed', 'gaza_al_nabulsi' => 'closed']);

        $this->actingAs($route->driver)->get(route('driver.dashboard'))->assertOk()
            ->assertSeeInOrder([self::DRIVER_NOTICE, self::PORT, self::NABULSI, self::ROUTE_IS_HIDDEN, 'حالة التشغيل']);
    }

    public function test_drivers_own_stops_are_counted_from_the_first_open_one(): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_seaport' => 'closed']);

        $dashboard = $this->actingAs($route->driver)->get(route('driver.dashboard'))->assertOk();

        $stops = Str::of($dashboard->getContent())->after('أجرة المحطات')->stripTags()->squish()->value();
        $this->assertStringStartsWith(self::NABULSI.' البداية '.self::BEACH.' 7 ₪', $stops);
    }

    public function test_driver_sees_what_the_warning_on_their_own_stops_means(): void
    {
        $route = $this->coastRoute();
        $this->markStops(['gaza_al_nabulsi' => 'warning']);

        $this->actingAs($route->driver)->get(route('driver.dashboard'))->assertOk()
            ->assertSeeInOrder([self::NABULSI, 'قرب منطقة خطرة', self::NEAR_DANGER]);
    }

    #[TestWith(['driver.dashboard'])]
    #[TestWith(['driver.route'])]
    public function test_driver_sees_no_notice_while_all_stops_are_open(string $page): void
    {
        $this->actingAs($this->coastRoute()->driver)->get(route($page))->assertOk()
            ->assertDontSee(self::DRIVER_NOTICE);
    }

    #[TestWith(['/', 'rider'])]
    #[TestWith(['/plan', 'rider'])]
    #[TestWith(['/driver/route', 'driver'])]
    public function test_pages_with_a_stop_list_explain_the_warning_and_its_date(string $page, string $role): void
    {
        $this->markStops(['gaza_al_nabulsi' => 'warning']);
        $this->actingAs($role === 'driver' ? $this->createDriver() : $this->createRider());

        $this->get($page)->assertOk()->assertSeeInOrder([self::NEAR_DANGER, 'أو أبعد قليلاً', '2026-12-25']);
    }

    #[TestWith(['/', 'rider'])]
    #[TestWith(['/plan', 'rider'])]
    #[TestWith(['/driver/route', 'driver'])]
    public function test_pages_with_a_stop_list_stay_quiet_when_no_stop_is_near_danger(string $page, string $role): void
    {
        $this->actingAs($role === 'driver' ? $this->createDriver() : $this->createRider());

        $this->get($page)->assertOk()->assertDontSee(self::NEAR_DANGER);
    }

    public function test_simulated_routes_use_only_open_stops(): void
    {
        $everyStop = array_column(File::json(base_path('data/gaza-gazetteer.json')), 'id');
        $open = ['deir_al_balah_beach', 'gaza_al_nabulsi', 'gaza_seaport'];
        $this->markStops(array_fill_keys(array_diff($everyStop, $open), 'closed'));

        $this->artisan('meshwar:simulate', ['--vehicles' => 3, '--bookings' => 0, '--requests' => 0])->assertSuccessful();

        $this->assertSame(3, DriverRoute::count());
        foreach (DriverRoute::toBase()->pluck('stops') as $savedStops) {
            $this->assertEmpty(array_diff(array_column(json_decode($savedStops, true), 'id'), $open));
        }
    }

    public function test_pages_name_the_last_map_check_so_that_phones_drop_older_lists(): void
    {
        $this->markStops(['gaza_seaport' => 'closed']);

        $response = $this->get('/');

        $response->assertOk()->assertSee("stopsCheckedOn: '2026-12-25'", escape: false);
    }

    #[TestWith(['/', 'rider'])]
    #[TestWith(['/plan', 'rider'])]
    #[TestWith(['/driver/route', 'driver'])]
    public function test_pages_ask_for_the_stop_list_only_after_the_phones_older_one_is_gone(string $page, string $role): void
    {
        $this->actingAs($role === 'driver' ? $this->createDriver() : $this->createRider());

        $response = $this->get($page);

        $response->assertOk()->assertSeeInOrder(['await phoneStorage.olderStopsGone;', route('api.gazetteer')], escape: false);
    }

    public function test_last_map_check_is_the_newest_date_in_the_list(): void
    {
        $gazetteer = new GazetteerService([
            ['id' => 'near', 'name_ar' => 'قريبة', 'status' => 'warning', 'status_checked_on' => '2026-12-25'],
            ['id' => 'inside', 'name_ar' => 'في الداخل', 'status' => 'closed', 'status_checked_on' => '2027-01-10'],
            ['id' => 'open', 'name_ar' => 'مفتوحة'],
        ]);

        $this->assertSame('2027-01-10', $gazetteer->lastCheckedOn());
    }

    /**
     * A misspelled status would leave a dangerous stop open, so this test reads the real list.
     */
    public function test_every_status_in_the_real_stop_list_is_known_and_dated(): void
    {
        $keys = ['id', 'name_ar', 'also', 'name_en', 'corridor', 'municipality', 'area', 'lat', 'lng', 'osm', 'type', 'status', 'status_checked_on', 'status_changed_at', 'closed_because'];

        foreach (File::json(base_path('data/gaza-gazetteer.json')) as $stop) {
            $this->assertSame([], array_diff(array_keys($stop), $keys), $stop['id']);
            $this->assertContains($stop['status'] ?? null, [null, 'closed', 'warning'], $stop['id']);
            $this->assertSame(isset($stop['status']), isset($stop['status_checked_on']), $stop['id']);
            $this->assertSame(isset($stop['closed_because']) ? ['closed', 'near_danger'] : null, isset($stop['closed_because']) ? [$stop['status'], $stop['closed_because']] : null, $stop['id']);
        }
    }

    /**
     * Both lie a little more than one kilometre from the Yellow Line. Nabil decided on 26 December 2026 to warn about them
     * anyway, so a new measurement alone is no reason to remove the warning.
     */
    #[TestWith(['gaza_asqula'])]
    #[TestWith(['gaza_al_sidra'])]
    public function test_stop_that_nabil_marked_by_hand_keeps_its_warning(string $id): void
    {
        $stop = collect(File::json(base_path('data/gaza-gazetteer.json')))->firstWhere('id', $id);

        $this->assertSame('warning', $stop['status']);
    }

    /**
     * The map puts these six outside the danger area, but close to it. Nabil decided on 26 December 2026 to close such
     * stops, so a new measurement alone is no reason to open them: the real place of north_al_falouja is 1.4 km away.
     */
    #[TestWith(['north_jabalia_camp'])]
    #[TestWith(['north_al_falouja'])]
    #[TestWith(['gaza_kuwait_roundabout'])]
    #[TestWith(['gaza_al_shujaia'])]
    #[TestWith(['gaza_netzarim'])]
    #[TestWith(['north_beit_lahia'])]
    public function test_stop_that_nabil_closed_near_danger_gives_the_true_reason(string $id): void
    {
        $gazetteer = new GazetteerService(File::json(base_path('data/gaza-gazetteer.json')));
        $name = $gazetteer->find($id, null)['name_ar'];

        $reason = $gazetteer->closedReason($name);

        $this->assertSame("أوقفنا محطة «{$name}» لأنها قريبة من منطقة عسكرية خطرة.", $reason);
        $this->assertFalse($gazetteer->isInsideDanger($id));
    }

    public function test_trip_names_the_closed_stop_its_route_used_to_pass(): void
    {
        $this->mainRoad('khan_younis_center_jalal', 'khan_younis_bani_suheila', 'deir_al_balah_al_baraka');
        $this->markStops(['khan_younis_bani_suheila' => 'closed']);

        $there = $this->plan(self::KHAN_YOUNIS, $this->nameOf('deir_al_balah_al_baraka'));
        $back = $this->plan($this->nameOf('deir_al_balah_al_baraka'), self::KHAN_YOUNIS);

        $this->assertSame([self::BANI_SUHEILA], $this->closedOnTheWay($there));
        $this->assertSame([self::BANI_SUHEILA], $this->closedOnTheWay($back));
    }

    public function test_trip_names_a_closed_stop_near_its_way_that_was_never_on_the_route(): void
    {
        $this->mainRoad('deir_al_balah_al_baraka', 'gaza_palestine_square');
        $this->markStops(['gaza_netzarim' => 'closed']);

        $trip = $this->plan($this->nameOf('deir_al_balah_al_baraka'), $this->nameOf('gaza_palestine_square'));

        $this->assertSame([self::NETZARIM], $this->closedOnTheWay($trip));
    }

    #[TestWith(['khan_younis_center_jalal', 'deir_al_balah_al_baraka'])]
    #[TestWith(['deir_al_balah_al_baraka', 'khan_younis_center_jalal'])]
    public function test_trip_that_ends_before_the_closed_stop_has_no_warning(string $from, string $to): void
    {
        $this->mainRoad('khan_younis_center_jalal', 'deir_al_balah_al_baraka', 'gaza_netzarim', 'gaza_palestine_square');
        $this->markStops(['gaza_netzarim' => 'closed']);

        $trip = $this->plan($this->nameOf($from), $this->nameOf($to));

        $this->assertSame([], $this->closedOnTheWay($trip->assertJsonPath('found', true)));
    }

    public function test_trip_along_the_coast_has_no_warning_about_the_main_road(): void
    {
        $this->coastRoute();
        $this->markStops(['gaza_netzarim' => 'closed', 'gaza_kuwait_roundabout' => 'closed']);

        $trip = $this->plan(self::BEACH, self::PORT);

        $this->assertSame([], $this->closedOnTheWay($trip->assertJsonPath('found', true)));
    }

    public function test_stop_closed_for_another_reason_is_not_called_a_danger(): void
    {
        $this->coastRoute();
        StopStatus::create(['stop_id' => 'gaza_al_nabulsi', 'status' => 'closed', 'checked_on' => today()]);
        $this->markStops([]);

        $trip = $this->plan(self::BEACH, self::PORT);

        $trip->assertJsonPath('itineraries.0.stops.*.name', [self::BEACH, self::PORT]);
        $this->assertSame([], $this->closedOnTheWay($trip));
    }

    public function test_phone_gets_the_closed_stops_on_the_way_for_the_time_without_internet(): void
    {
        $this->mainRoad('deir_al_balah_al_baraka', 'gaza_netzarim', 'gaza_palestine_square');
        $this->markStops(['gaza_netzarim' => 'closed']);

        $this->getJson('/api/routes/graph')->assertOk()
            ->assertJsonMissingPath('routes.0.stops.0.closed_on_the_way')
            ->assertJsonPath('routes.0.stops.1.closed_on_the_way', [self::NETZARIM]);
    }

    public function test_planner_page_has_a_place_for_the_danger_on_the_way(): void
    {
        $this->get('/plan')->assertOk()->assertSee('x-text="dangerOnTheWay(itin)"', escape: false);
    }

    private function coastRoute(): DriverRoute
    {
        return $this->createRoute($this->createDriver(), [
            'name' => 'خط الساحل',
            'start_point' => self::PORT,
            'stops' => [
                ['order' => 1, 'id' => 'gaza_seaport', 'name' => self::PORT, 'lat' => 31.527, 'lng' => 34.433, 'fare_ils' => 0],
                // Older routes were saved without stop ids
                ['order' => 2, 'name' => self::NABULSI, 'lat' => 31.488, 'lng' => 34.408, 'fare_ils' => 5],
                ['order' => 3, 'id' => 'deir_al_balah_beach', 'name' => self::BEACH, 'lat' => 31.412, 'lng' => 34.341, 'fare_ils' => 7],
            ],
        ]);
    }

    /**
     * A route through these stops, each at its place on the map.
     */
    private function mainRoad(string ...$ids): DriverRoute
    {
        return $this->createRoute($this->createDriver(), [
            'start_point' => $this->nameOf($ids[0]),
            'stops' => array_map(fn (string $id): array => ['id' => $id, 'name' => $this->nameOf($id), 'fare_ils' => 5], $ids),
        ]);
    }

    private function nameOf(string $id): string
    {
        return app(GazetteerService::class)->find($id, null)['name_ar'];
    }

    /**
     * @return list<string>
     */
    private function closedOnTheWay(TestResponse $trip): array
    {
        return collect($trip->json('itineraries.0.stops'))->pluck('closed_on_the_way')->filter()->flatten()->all();
    }

    private function plan(string $from, string $to): TestResponse
    {
        return $this->getJson('/api/rides/plan?'.http_build_query(['from' => $from, 'to' => $to]))->assertOk();
    }
}
