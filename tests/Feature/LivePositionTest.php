<?php

namespace Tests\Feature;

use App\Models\DriverRoute;
use App\Models\User;
use App\Services\RouteDriftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class LivePositionTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    /** Halfway between two stops that are 9.6 km apart */
    private const array BETWEEN_STOPS = ['lat' => 31.48775, 'lng' => 34.4121];

    /** 1.9 km from the line between those two stops */
    private const array OFF_THE_LINE = ['lat' => 31.48775, 'lng' => 34.3900];

    #[TestWith([30, 0, 'الآن (أقل من دقيقة)'])]
    #[TestWith([60, 1, 'منذ دقيقة واحدة'])]
    #[TestWith([5 * 60, 5, 'منذ 5 دقائق'])]
    #[TestWith([59 * 60, 59, 'منذ 59 دقيقة'])]
    #[TestWith([90 * 60, 90, 'منذ ساعة و30 دقيقة'])]
    #[TestWith([3 * 3600, 180, 'منذ 3 ساعات'])]
    public function test_age_of_a_position_is_the_time_since_it_was_sent(int $secondsAgo, int $minutes, string $words): void
    {
        $this->freezeSecond();

        $route = new DriverRoute(['last_position_at' => now()->subSeconds($secondsAgo)]);

        $this->assertSame($minutes, $route->position_age_minutes);
        $this->assertSame($words, $route->position_age_arabic);
    }

    public function test_a_route_without_a_position_has_no_age(): void
    {
        $route = new DriverRoute;

        $this->assertNull($route->position_age_minutes);
        $this->assertSame('غير متوفر', $route->position_age_arabic);
    }

    public function test_the_map_gets_the_same_time_of_a_position_as_the_list(): void
    {
        $this->freezeSecond();
        $this->createRoute($this->createDriver(), $this->onLiveTrip(['last_position_at' => now()->subMinutes(20)]));

        $pins = $this->getJson('/api/rides/map-pins');
        $list = $this->getJson('/api/rides/active-vehicles');

        $pins->assertJsonPath('pins.0.last_position_at', now()->subMinutes(20)->toISOString());
        $list->assertJsonPath('vehicles.0.last_position_at', now()->subMinutes(20)->toISOString());
    }

    public function test_riders_see_the_real_age_of_a_position_everywhere(): void
    {
        $this->freezeSecond();
        $rider = $this->createRider();
        $this->createBooking($rider, $this->createRoute($this->createDriver(), $this->onLiveTrip(['last_position_at' => now()->subMinutes(45)])));

        $this->getJson('/api/rides/map-pins')->assertJsonPath('pins.0.position_age_arabic', 'منذ 45 دقيقة');
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.position_age_arabic', 'منذ 45 دقيقة');
        $this->getJson('/api/rides/plan?from=دير البلح&to=ميناء غزة')
            ->assertJsonPath('itineraries.0.vehicle.position_age_arabic', 'منذ 45 دقيقة');
        $this->actingAs($rider)->getJson('/api/rider/bookings')
            ->assertJsonPath('bookings.0.route.position_age_arabic', 'منذ 45 دقيقة');
    }

    public function test_riders_see_the_name_of_the_stop_nearest_to_the_vehicle(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);

        $response = $this->actingAs($driver)->postJson('/api/driver/position', [
            'lat' => 31.4470,
            'lng' => 34.3890,
            'landmark' => 'نص كتبه الهاتف',
            'is_trip_active' => true,
        ]);

        $response->assertOk()->assertJsonPath('position.landmark', 'دوار النصيرات');
        $this->getJson('/api/rides/map-pins')->assertJsonPath('pins.0.last_landmark', 'دوار النصيرات');
    }

    public function test_ending_a_trip_ends_it_on_every_route_of_the_driver(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $yesterdaysRoute = $this->createRoute($driver, $this->onLiveTrip(['is_active' => false]));

        $response = $this->actingAs($driver)->postJson('/api/driver/position', ['is_trip_active' => false]);

        $response->assertOk();
        $this->assertFalse($yesterdaysRoute->fresh()->is_trip_active);
        $this->assertNull($yesterdaysRoute->fresh()->last_latitude);
    }

    /**
     * @param  array{lat: float, lng: float}  $position
     */
    #[DataProvider('positions')]
    public function test_off_route_is_measured_to_the_line_between_stops(array $position, bool $isOff): void
    {
        $route = $this->createRoute($this->createDriver(), $this->onLiveTrip([
            'last_latitude' => $position['lat'],
            'last_longitude' => $position['lng'],
        ]));

        $drift = app(RouteDriftService::class)->checkDrift($route);

        $this->assertSame($isOff, $drift['drifting']);
    }

    /**
     * @return array<string, array{0: array{lat: float, lng: float}, 1: bool}>
     */
    public static function positions(): array
    {
        return [
            'on a stop' => [['lat' => 31.4485, 'lng' => 34.3912], false],
            'halfway between two stops' => [self::BETWEEN_STOPS, false],
            'away from the line' => [self::OFF_THE_LINE, true],
            'past the last stop' => [['lat' => 31.5500, 'lng' => 34.4450], true],
        ];
    }

    public function test_riders_of_today_hear_once_that_their_vehicle_left_its_route(): void
    {
        [$driver, $rider, $route] = $this->driverWithRider();

        $this->drive($driver, [self::BETWEEN_STOPS, self::OFF_THE_LINE, self::OFF_THE_LINE, self::OFF_THE_LINE]);
        $this->drive($driver, [self::BETWEEN_STOPS, self::OFF_THE_LINE, self::OFF_THE_LINE]);

        $notification = $rider->notifications()->sole();
        $this->assertStringContainsString($route->name, $notification->data['message']);
        $this->assertSame('/bookings', $notification->data['action_url']);
        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_every_rider_hears_about_their_own_booking(): void
    {
        [$driver, $rider, $route] = $this->driverWithRider();
        $secondRider = $this->createRider(['phone' => '0599000003']);
        $this->createBooking($secondRider, $route, ['status' => 'boarded']);

        $this->drive($driver, [self::BETWEEN_STOPS, self::OFF_THE_LINE, self::OFF_THE_LINE]);

        $this->assertSame(1, $rider->notifications()->count());
        $this->assertSame(1, $secondRider->notifications()->count());
    }

    /**
     * @param  list<array{lat: float, lng: float}>  $positions
     */
    #[TestWith([[self::BETWEEN_STOPS, self::OFF_THE_LINE, self::BETWEEN_STOPS, self::OFF_THE_LINE]])]
    #[TestWith([[self::OFF_THE_LINE, self::OFF_THE_LINE, self::OFF_THE_LINE, self::BETWEEN_STOPS]])]
    public function test_riders_hear_nothing_about_a_single_odd_position_or_the_way_to_the_route(array $positions): void
    {
        [$driver, $rider] = $this->driverWithRider();

        $this->drive($driver, $positions);

        $this->assertSame(0, $rider->notifications()->count());
    }

    public function test_the_same_odd_position_sent_twice_by_tapping_again_counts_once(): void
    {
        [$driver, $rider] = $this->driverWithRider();

        $this->drive($driver, [self::BETWEEN_STOPS, self::OFF_THE_LINE, self::OFF_THE_LINE], secondsApart: 5);

        $this->assertSame(0, $rider->notifications()->count());
    }

    #[TestWith([['status' => 'cancelled_by_rider']])]
    #[TestWith([['status' => 'completed']])]
    #[TestWith([['travel_date' => 'tomorrow']])]
    public function test_only_riders_who_travel_today_hear_that_a_vehicle_left_its_route(array $booking): void
    {
        [$driver, $rider] = $this->driverWithRider($booking);

        $this->drive($driver, [self::BETWEEN_STOPS, self::OFF_THE_LINE, self::OFF_THE_LINE]);

        $this->assertSame(0, $rider->notifications()->count());
    }

    /**
     * @param  array<string, mixed>  $booking
     * @return array{0: User, 1: User, 2: DriverRoute}
     */
    private function driverWithRider(array $booking = []): array
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $route = $this->createRoute($driver);
        $this->createBooking($rider, $route, $booking);

        return [$driver, $rider, $route];
    }

    /**
     * @param  list<array{lat: float, lng: float}>  $positions
     */
    private function drive(User $driver, array $positions, int $secondsApart = 15): void
    {
        foreach ($positions as $position) {
            $this->travel($secondsApart)->seconds();
            $this->actingAs($driver->fresh())->postJson('/api/driver/position', [...$position, 'is_trip_active' => true])->assertOk();
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function onLiveTrip(array $changes = []): array
    {
        return [
            'is_trip_active' => true,
            'last_latitude' => 31.4485,
            'last_longitude' => 34.3912,
            'last_landmark' => 'دوار النصيرات',
            'last_position_at' => now(),
            ...$changes,
        ];
    }
}
