<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * Every 30 seconds a phone asks only for what is live in its list. The version tells it when the rest changed as well.
 */
class LiveRefreshTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string LIST = '/api/rides/active-vehicles?page=1';

    public function test_new_position_and_booking_arrive_without_the_whole_list(): void
    {
        $driver = $this->createDriver(['seat_count' => 7]);
        $route = $this->createRoute($driver, ['is_trip_active' => true, 'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_landmark' => 'دير البلح', 'last_position_at' => now()]);
        $version = $this->get(self::LIST)->json('version');
        $this->createBooking($this->createRider(), $route, ['seats' => 2]);
        $route->update(['last_latitude' => 31.5, 'last_landmark' => 'دوار النصيرات', 'last_position_at' => now(), 'status' => 'temporary_route']);

        $refresh = $this->get(self::LIST.'&live_only=1');

        $refresh->assertOk()
            ->assertJsonPath('version', $version)
            ->assertJsonPath('vehicles.0.free_seats', 5)
            ->assertJsonPath('vehicles.0.last_latitude', 31.5)
            ->assertJsonPath('vehicles.0.last_landmark', 'دوار النصيرات')
            ->assertJsonPath('vehicles.0.status', 'temporary_route');
    }

    #[TestWith(['photos', ['/images/sample-car.svg']])]
    #[TestWith(['license_plate', 'غزة - 9'])]
    #[TestWith(['seat_count', 3])]
    #[TestWith(['status', 'maintenance'])]
    public function test_vehicle_that_its_driver_edits_gives_the_list_another_version(string $field, mixed $value): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $version = $this->get(self::LIST)->json('version');

        $driver->vehicle->update([$field => $value]);

        $this->assertNotSame($version, $this->get(self::LIST.'&live_only=1')->json('version'));
    }

    public function test_new_fare_gives_the_list_another_version(): void
    {
        $route = $this->createRoute($this->createDriver());
        $version = $this->get(self::LIST)->json('version');

        $stops = $route->stops;
        $stops[2]['fare_ils'] = 15;
        $route->update(['stops' => $stops]);

        $this->assertNotSame($version, $this->get(self::LIST.'&live_only=1')->json('version'));
    }

    public function test_turning_the_demo_on_gives_the_list_another_version(): void
    {
        $version = $this->get(self::LIST)->json('version');

        $this->turnDemoOn();

        $this->assertNotSame($version, $this->get(self::LIST.'&live_only=1')->json('version'));
    }

    public function test_time_that_passes_does_not_ask_for_the_whole_list_again(): void
    {
        $this->createRoute($this->createDriver(), ['is_trip_active' => true, 'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_landmark' => 'دير البلح', 'last_position_at' => now()]);
        $version = $this->get(self::LIST)->json('version');

        $this->travel(20)->minutes();

        $this->get(self::LIST.'&live_only=1')->assertJsonPath('version', $version)->assertJsonPath('vehicles.0.position_age_minutes', 20);
    }

    public function test_demo_cars_do_not_ask_for_the_whole_list_again_and_again(): void
    {
        $this->turnDemoOn();
        $list = $this->get(self::LIST);

        $this->travel(20)->minutes();

        $list->assertJsonCount(5, 'demo_vehicles');
        $this->assertSame($list->json('version'), $this->get(self::LIST.'&live_only=1')->json('version'));
    }
}
