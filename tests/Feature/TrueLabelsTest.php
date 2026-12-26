<?php

namespace Tests\Feature;

use App\Models\DriverRoute;
use App\Models\LocationShare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * A label says only what is true for what the person chose, and names places instead of numbers.
 */
class TrueLabelsTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const array LIVE = ['is_trip_active' => true, 'last_latitude' => 31.4170, 'last_longitude' => 34.3500, 'last_landmark' => 'دير البلح'];

    #[TestWith([[]])]
    #[TestWith([['from' => 'دير البلح']])]
    #[TestWith([['to' => 'ميناء غزة']])]
    public function test_vehicle_is_not_said_to_go_a_riders_way_before_both_places_are_chosen(array $search): void
    {
        $this->createRoute($this->createDriver(), [...self::LIVE, 'last_position_at' => now()]);

        $response = $this->getJson('/api/rides/active-vehicles?'.http_build_query($search));

        $response->assertOk()
            ->assertJsonPath('vehicles.0.direction_match', null)
            ->assertJsonPath('vehicles.0.direction_match_arabic', null);
    }

    #[TestWith([true, 'متجه لوجهتك الآن'])]
    #[TestWith([false, 'بنفس اتجاهك'])]
    public function test_vehicle_heads_for_the_rider_now_only_during_a_trip(bool $isOnTrip, string $label): void
    {
        $this->createRoute($this->createDriver(), $isOnTrip ? [...self::LIVE, 'last_position_at' => now()] : []);

        $response = $this->getJson('/api/rides/active-vehicles?'.http_build_query(['from' => 'دير البلح', 'to' => 'ميناء غزة']));

        $response->assertOk()
            ->assertJsonPath('vehicles.0.direction_match', 'active')
            ->assertJsonPath('vehicles.0.direction_match_arabic', $label);
    }

    public function test_direction_of_today_says_nothing_about_a_later_day(): void
    {
        $this->createRoute($this->createDriver(), ['active_direction' => 'return']);

        $response = $this->getJson('/api/rides/active-vehicles?'.http_build_query([
            'from' => 'دير البلح',
            'to' => 'ميناء غزة',
            'date' => '2027-01-03',
            'same_direction_only' => 1,
        ]));

        $response->assertOk()
            ->assertJsonCount(1, 'vehicles')
            ->assertJsonPath('vehicles.0.direction_match', null)
            ->assertJsonPath('vehicles.0.direction_match_arabic', null);
    }

    public function test_route_name_saved_with_typed_arrows_shows_a_two_way_sign(): void
    {
        $route = $this->createRoute($this->createDriver(), ['name' => 'رفح <-> غزة']);

        $this->assertSame('رفح ⇄ غزة', $route->fresh()->name);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.route_name', 'رفح ⇄ غزة');
    }

    public function test_driver_sees_near_which_stop_a_sharing_rider_is(): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($driver));
        LocationShare::create([
            'booking_id' => $booking->id,
            'rider_id' => $rider->id,
            'driver_id' => $driver->id,
            'status' => 'active',
            'expires_at' => now()->addHour(),
            'last_latitude' => 31.4490,
            'last_longitude' => 34.3900,
            'last_shared_at' => now()->subMinutes(3),
        ]);

        $response = $this->actingAs($driver)->getJson('/api/driver/manifest');

        $response->assertOk()
            ->assertJsonPath('manifest.0.location_share.nearest_stop', 'دوار النصيرات')
            ->assertJsonPath('manifest.0.location_share.last_shared_at', now()->subMinutes(3)->toISOString());
    }

    #[TestWith(['requested'])]
    #[TestWith(['ended'])]
    public function test_driver_learns_no_place_of_a_rider_who_is_not_sharing(string $status): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($driver));
        LocationShare::create([
            'booking_id' => $booking->id,
            'rider_id' => $rider->id,
            'driver_id' => $driver->id,
            'status' => $status,
            'expires_at' => now()->addHour(),
            'last_latitude' => 31.4490,
            'last_longitude' => 34.3900,
        ]);

        $response = $this->actingAs($driver)->getJson('/api/driver/manifest');

        $response->assertOk()->assertJsonPath('manifest.0.location_share.nearest_stop', null);
    }

    public function test_same_stop_twice_in_a_row_is_refused(): void
    {
        $driver = $this->createDriver();
        [$first, $second] = $this->twoStops();

        $response = $this->actingAs($driver)->postJson('/api/driver/route', $this->routeWith([$first, $second, $second]));

        $response->assertUnprocessable()->assertJsonPath('message', "المحطة «{$second['name']}» مكررة مرتين متتاليتين. احذف واحدة منهما.");
        $this->assertSame(0, DriverRoute::count());
    }

    public function test_route_may_come_back_to_a_stop_later(): void
    {
        $driver = $this->createDriver();
        [$first, $second] = $this->twoStops();

        $response = $this->actingAs($driver)->postJson('/api/driver/route', $this->routeWith([$first, $second, $first]));

        $response->assertOk();
        $this->assertCount(3, DriverRoute::sole()->stops);
    }

    public function test_driver_reads_the_number_of_booked_seats_without_a_wrong_plural(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'seats' => 1]);

        $response->assertCreated();
        $message = DatabaseNotification::where('notifiable_id', $driver->id)->sole()->data['message'];
        $this->assertStringContainsString('المقاعد: 1', $message);
        $this->assertStringNotContainsString('1 مقاعد', $message);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function twoStops(): array
    {
        return array_map(
            fn (array $stop): array => ['id' => $stop['id'], 'name' => $stop['name_ar']],
            array_slice($this->getJson('/api/gazetteer')->json('landmarks'), 0, 2),
        );
    }

    /**
     * @param  list<array{id: string, name: string}>  $stops
     * @return array<string, mixed>
     */
    private function routeWith(array $stops): array
    {
        return [
            'name' => 'خط للتجربة',
            'first_trip_time' => '07:00',
            'stops' => array_map(fn (array $stop, int $index): array => [...$stop, 'order' => $index + 1, 'fare_ils' => 0], $stops, array_keys($stops)),
        ];
    }
}
