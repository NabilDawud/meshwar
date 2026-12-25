<?php

namespace Tests\Feature;

use App\Models\DriverSchedule;
use App\Services\DemoCars;
use App\Services\GazetteerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class DemoCarsTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string MAWASI = 'مواصي خان يونس - شارع الرشيد';

    private const string BEACH = 'بحر دير البلح - شارع الرشيد';

    private const string PORT = 'ميناء غزة - شارع الرشيد';

    public function test_demo_cars_are_off_until_the_admin_turns_them_on(): void
    {
        $list = $this->getJson('/api/rides/active-vehicles');
        $plan = $this->getJson('/api/rides/plan?'.http_build_query(['from' => self::MAWASI, 'to' => self::PORT]));
        $graph = $this->getJson('/api/routes/graph');

        $list->assertOk()->assertJsonPath('demo_vehicles', []);
        $plan->assertOk()->assertJsonPath('demo_trips', []);
        $graph->assertOk()->assertJsonPath('demo_routes', []);
    }

    #[TestWith(['/api/rides/active-vehicles'])]
    #[TestWith(['/api/rides/active-vehicles?page=1'])]
    public function test_five_demo_cars_come_in_a_list_of_their_own(string $address): void
    {
        $this->turnDemoOn();

        $response = $this->getJson($address);

        $response->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonPath('vehicles', [])
            ->assertJsonCount(5, 'demo_vehicles');
    }

    public function test_demo_car_has_no_driver_phone_position_or_time(): void
    {
        $this->turnDemoOn();

        $car = $this->getJson('/api/rides/active-vehicles')->json('demo_vehicles.0');

        $this->assertSame(['id', 'label', 'vehicle_type', 'vehicle_type_arabic', 'seat_count', 'route_name', 'stops'], array_keys($car));
        $this->assertSame('تجريبي', $car['label']);
        $this->assertSame(['id', 'name', 'lat', 'lng', 'fare_ils', 'fare_from_start'], array_keys($car['stops'][0]));
    }

    public function test_demo_cars_never_appear_among_the_live_positions_on_the_map(): void
    {
        $this->turnDemoOn();

        $response = $this->getJson('/api/rides/map-pins');

        $response->assertOk()->assertJsonPath('count', 0)->assertJsonPath('pins', []);
    }

    /**
     * The names and places come from the real list, so a misspelled stop would leave a car out.
     */
    public function test_all_five_cars_run_on_the_real_stop_list_as_it_is_today(): void
    {
        $gazetteer = new GazetteerService(File::json(base_path('data/gaza-gazetteer.json')));

        $cars = (new DemoCars($gazetteer))->all();

        $this->assertCount(5, $cars);
        foreach ($cars as $car) {
            $this->assertGreaterThanOrEqual(3, count($car['stops']), $car['route_name']);
        }
    }

    #[TestWith(['warning'])]
    #[TestWith(['closed'])]
    public function test_demo_cars_leave_out_a_stop_that_is_closed_or_near_danger(string $status): void
    {
        $this->turnDemoOn();
        $this->markStops(['gaza_seaport' => $status]);

        $cars = $this->getJson('/api/rides/active-vehicles')->json('demo_vehicles');

        $this->assertCount(5, $cars);
        $this->assertStringNotContainsString(self::PORT, json_encode($cars, JSON_UNESCAPED_UNICODE));
    }

    public function test_demo_car_with_one_stop_left_is_not_shown(): void
    {
        $this->turnDemoOn();
        $this->markStops(['deir_al_balah_beach' => 'closed', 'gaza_al_nabulsi' => 'warning', 'gaza_seaport' => 'closed']);

        $cars = $this->getJson('/api/rides/active-vehicles')->json('demo_vehicles');

        $this->assertSame([3, 4, 5], array_column($cars, 'id'));
    }

    public function test_one_real_car_hides_all_demo_cars_even_when_the_search_leaves_it_out(): void
    {
        $this->turnDemoOn();
        $this->createRoute($this->createDriver());

        $all = $this->getJson('/api/rides/active-vehicles');
        $search = $this->getJson('/api/rides/active-vehicles?'.http_build_query(['from' => self::MAWASI]));

        $all->assertJsonCount(1, 'vehicles')->assertJsonPath('demo_vehicles', []);
        $search->assertJsonCount(0, 'vehicles')->assertJsonPath('demo_vehicles', []);
    }

    public function test_real_car_hides_demo_cars_only_on_the_days_it_is_available(): void
    {
        $this->turnDemoOn();
        $this->createRoute($this->createDriver(), ['status' => 'off_route']);

        $today = $this->getJson('/api/rides/active-vehicles');
        $tomorrow = $this->getJson('/api/rides/active-vehicles?date='.today()->addDay()->toDateString());

        $today->assertJsonCount(0, 'vehicles')->assertJsonCount(5, 'demo_vehicles');
        $tomorrow->assertJsonCount(1, 'vehicles')->assertJsonPath('demo_vehicles', []);
    }

    /**
     * A driver can start a trip on a day off. The car is on the map and in the list then.
     */
    public function test_real_car_on_a_trip_on_its_day_off_hides_demo_cars_too(): void
    {
        $this->turnDemoOn();
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, [
            'is_trip_active' => true, 'last_latitude' => 31.417, 'last_longitude' => 34.35, 'last_position_at' => now(),
        ]);
        DriverSchedule::create(['driver_id' => $driver->id, 'route_id' => $route->id, 'day_of_week' => today()->dayOfWeek, 'is_day_off' => true]);

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertJsonCount(1, 'vehicles')->assertJsonPath('demo_vehicles', []);
        $this->getJson('/api/rides/map-pins')->assertJsonPath('count', 1);
    }

    public function test_car_of_a_suspended_driver_does_not_hide_demo_cars(): void
    {
        $this->turnDemoOn();
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $driver->forceFill(['suspended_at' => now()])->save();

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertJsonCount(5, 'demo_vehicles');
    }

    public function test_search_finds_only_demo_cars_that_go_that_way(): void
    {
        $this->turnDemoOn();

        $north = $this->getJson('/api/rides/active-vehicles?'.http_build_query(['from' => self::MAWASI, 'to' => self::PORT]));
        $south = $this->getJson('/api/rides/active-vehicles?'.http_build_query(['from' => self::PORT, 'to' => self::MAWASI]));

        $this->assertSame([1], $north->json('demo_vehicles.*.id'));
        $this->assertSame([2], $south->json('demo_vehicles.*.id'));
    }

    public function test_planner_offers_a_demo_car_apart_from_the_answer_that_no_real_trip_fits(): void
    {
        $this->turnDemoOn();
        config(['services.gemini.key' => 'key', 'services.anthropic.key' => 'key']);
        Http::fake();

        $response = $this->getJson('/api/rides/plan?'.http_build_query(['from' => self::BEACH, 'to' => self::PORT]));

        $response->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('itineraries', [])
            ->assertJsonCount(1, 'demo_trips')
            ->assertJsonPath('demo_trips.0.label', 'تجريبي')
            ->assertJsonPath('demo_trips.0.from_stop', self::BEACH)
            ->assertJsonPath('demo_trips.0.to_stop', self::PORT)
            ->assertJsonPath('demo_trips.0.fare_ils', 8);
        Http::assertNothingSent();
    }

    public function test_closed_stop_on_the_way_does_not_make_a_demo_trip_cheaper(): void
    {
        $this->turnDemoOn();
        $this->markStops(['gaza_al_nabulsi' => 'closed']);

        $response = $this->getJson('/api/rides/plan?'.http_build_query(['from' => self::BEACH, 'to' => self::PORT]));

        $response->assertOk()->assertJsonPath('demo_trips.0.fare_ils', 8);
    }

    public function test_planner_shows_no_demo_car_when_a_real_trip_fits(): void
    {
        $this->turnDemoOn();
        $this->createRoute($this->createDriver(), ['stops' => [
            ['id' => 'deir_al_balah_beach', 'name' => self::BEACH, 'lat' => 31.412, 'lng' => 34.341, 'fare_ils' => 0],
            ['id' => 'gaza_seaport', 'name' => self::PORT, 'lat' => 31.527, 'lng' => 34.433, 'fare_ils' => 10],
        ]]);

        $response = $this->getJson('/api/rides/plan?'.http_build_query(['from' => self::BEACH, 'to' => self::PORT]));

        $response->assertJsonPath('found', true)->assertJsonCount(1, 'itineraries')->assertJsonMissingPath('demo_trips');
    }

    #[TestWith([['from' => self::BEACH]])]
    #[TestWith([['from' => self::BEACH, 'to' => self::BEACH]])]
    public function test_planner_offers_no_demo_car_for_an_unfinished_question(array $question): void
    {
        $this->turnDemoOn();

        $response = $this->getJson('/api/rides/plan?'.http_build_query($question));

        $response->assertOk()->assertJsonPath('demo_trips', []);
    }

    public function test_offline_planner_gets_demo_cars_apart_from_real_routes(): void
    {
        $this->turnDemoOn();

        $response = $this->getJson('/api/routes/graph');

        $response->assertJsonPath('count', 0)->assertJsonPath('routes', [])->assertJsonCount(5, 'demo_routes');
    }

    public function test_pages_name_the_last_switch_so_that_phones_drop_what_they_saved_before(): void
    {
        $this->markStops(['gaza_seaport' => 'closed']);
        $this->travelTo('2027-01-10 09:30:00');
        $this->turnDemoOn();

        $response = $this->get('/');

        $response->assertOk()->assertSee("stopsCheckedOn: '2027-01-10 09:30:00'", escape: false);
    }

    public function test_home_page_labels_demo_cars_and_warns_before_the_booking(): void
    {
        $this->actingAs($this->createRider());

        $response = $this->get('/');

        $response->assertOk()->assertSeeInOrder(['x-text="car.label"', 'لن تأتي أي سيارة', 'حجز تجريبي - لن تأتي سيارة'], escape: false);
    }

    public function test_guest_signs_in_before_trying_a_demo_booking(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('سجّل الدخول لتجربة الحجز')
            ->assertDontSee('حجز تجريبي - لن تأتي سيارة');
    }
}
