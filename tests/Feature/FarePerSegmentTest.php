<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverRoute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * A driver types what each segment costs: the way from the stop before to this one. A trip costs all its segments together,
 * and every screen gets that from the same place.
 */
class FarePerSegmentTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    /**
     * @param  list<int|float|string|null>  $typed
     */
    #[TestWith([[0, 3, 4, 5], 'أ', 'د', 12])]
    #[TestWith([[0, 3, 4, 5], 'ب', 'ج', 4])]
    #[TestWith([[0, 5, 5, 5], 'ب', 'د', 10])]
    #[TestWith([[0, 5, 10, 5], 'أ', 'د', 20])]
    #[TestWith([[0, 2.5, 4, 5], 'أ', 'ج', 6.5])]
    #[TestWith([[9, 3, 4, 5], 'أ', 'ب', 3])]
    #[TestWith([[null, '3', null, 5], 'أ', 'د', 8])]
    public function test_trip_costs_its_segments_together_on_every_screen(array $typed, string $from, string $to, int|float $fare): void
    {
        $route = $this->routeWithFares($typed);

        $list = $this->get('/api/rides/active-vehicles?'.http_build_query(['from' => $from, 'to' => $to]));
        $plan = $this->get('/api/rides/plan?'.http_build_query(['from' => $from, 'to' => $to]));
        $booking = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => $from, 'dropoff_stop' => $to]);

        $this->assertEquals($fare, $list->json('vehicles.0.segment_fare_ils'));
        $this->assertEquals($fare, $this->fromStart($list->json('vehicles.0.stops'), $to) - $this->fromStart($list->json('vehicles.0.stops'), $from));
        $this->assertEquals($fare, $plan->json('itineraries.0.total_fare_ils'));
        $booking->assertCreated();
        $this->assertEquals($fare, $booking->json('booking.fare_ils'));
    }

    public function test_way_back_costs_the_same_and_seats_multiply_it(): void
    {
        $route = $this->routeWithFares([0, 3, 4, 5]);

        $booking = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => 'د', 'dropoff_stop' => 'ب', 'seats' => 2]);

        $booking->assertCreated();
        $this->assertSame('18.00', Booking::sole()->fare_ils);
    }

    #[TestWith(['from', 'د'])]
    #[TestWith(['to', 'أ'])]
    public function test_search_for_one_end_of_the_route_shows_the_fare_of_the_way_back(string $field, string $stop): void
    {
        $this->routeWithFares([0, 3, 4, 5]);

        $list = $this->get('/api/rides/active-vehicles?'.http_build_query([$field => $stop]));

        $this->assertEquals(12, $list->json('vehicles.0.segment_fare_ils'));
    }

    public function test_transfer_costs_both_legs(): void
    {
        $this->routeWithFares([0, 3, 4, 5]);
        $second = $this->createRoute($this->createDriver(), ['stops' => $this->stops(['ج' => 0, 'هـ' => 6, 'و' => 7])]);

        $plan = $this->get('/api/rides/plan?'.http_build_query(['from' => 'أ', 'to' => 'و']));

        $plan->assertOk()->assertJsonPath('itineraries.0.leg_2.route_id', $second->id);
        $this->assertEquals([7, 13, 20], [$plan->json('itineraries.0.leg_1.fare_ils'), $plan->json('itineraries.0.leg_2.fare_ils'), $plan->json('itineraries.0.total_fare_ils')]);
    }

    public function test_transfer_with_one_unknown_leg_has_no_total(): void
    {
        $this->routeWithFares([0, 3, 4, 5]);
        $this->createRoute($this->createDriver(), ['stops' => $this->stops(['ج' => 0, 'هـ' => 0])]);

        $plan = $this->get('/api/rides/plan?'.http_build_query(['from' => 'أ', 'to' => 'هـ']));

        $this->assertEquals([7, 0, 0], [$plan->json('itineraries.0.leg_1.fare_ils'), $plan->json('itineraries.0.leg_2.fare_ils'), $plan->json('itineraries.0.total_fare_ils')]);
    }

    public function test_closed_stop_does_not_make_the_way_past_it_cheaper(): void
    {
        $route = $this->createRoute($this->createDriver(), ['stops' => $this->stops([
            'بحر دير البلح - شارع الرشيد' => 0, 'دوار النابلسي - شارع الرشيد' => 5, 'ميناء غزة - شارع الرشيد' => 7,
        ])]);

        $this->markStops(['gaza_al_nabulsi' => 'closed']);

        $stops = $route->fresh()->stops;
        $this->assertCount(2, $stops);
        $this->assertEquals([0, 12], array_column($stops, 'fare_ils'));
        $this->assertEquals([0, 12], array_column($stops, 'fare_from_start'));
    }

    public function test_closed_first_stop_leaves_the_fare_of_the_open_way(): void
    {
        $route = $this->createRoute($this->createDriver(), ['stops' => $this->stops([
            'ميناء غزة - شارع الرشيد' => 0, 'دوار النابلسي - شارع الرشيد' => 5, 'بحر دير البلح - شارع الرشيد' => 7,
        ])]);

        $this->markStops(['gaza_seaport' => 'closed']);

        $this->assertEquals([0, 7], array_column($route->fresh()->stops, 'fare_from_start'));
    }

    public function test_fare_the_driver_never_typed_is_not_made_up(): void
    {
        $route = $this->routeWithFares([0, 0, 0, 0]);

        $list = $this->get('/api/rides/active-vehicles');
        $plan = $this->get('/api/rides/plan?'.http_build_query(['from' => 'أ', 'to' => 'د']));
        $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'pickup_stop' => 'أ', 'dropoff_stop' => 'د'])->assertCreated();

        $this->assertEquals(0, $list->json('vehicles.0.segment_fare_ils'));
        $this->assertEquals(0, $plan->json('itineraries.0.total_fare_ils'));
        $this->assertSame('0.00', Booking::sole()->fare_ils);
    }

    public function test_trip_completed_without_an_amount_keeps_the_booked_fare(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $booking = $this->createBooking($this->createRider(), $route, ['status' => 'boarded', 'fare_ils' => 0]);

        $this->actingAs($driver)->postJson("/api/bookings/{$booking->id}/complete")->assertOk();

        $this->assertSame('0.00', $booking->fresh()->fare_ils);
    }

    public function test_impossible_fare_is_not_saved(): void
    {
        $driver = $this->createDriver();

        $response = $this->actingAs($driver)->postJson('/api/driver/route', [
            'name' => 'خط الساحل',
            'first_trip_time' => '07:00',
            'stops' => [
                ['order' => 1, 'id' => 'deir_al_balah_beach', 'name' => 'بحر دير البلح - شارع الرشيد'],
                ['order' => 2, 'id' => 'khan_younis_mawasi', 'name' => 'مواصي خان يونس - شارع الرشيد', 'fare_ils' => 1000],
            ],
        ]);

        $response->assertUnprocessable()->assertJsonPath('message', 'أجرة المقطع لا تزيد عن 999 شيكل.');
        $this->assertSame(0, DriverRoute::count());
    }

    /**
     * @param  list<int|float|string|null>  $typed
     */
    private function routeWithFares(array $typed): DriverRoute
    {
        return $this->createRoute($this->createDriver(), ['start_point' => 'أ', 'stops' => $this->stops(array_combine(['أ', 'ب', 'ج', 'د'], $typed))]);
    }

    /**
     * @param  array<string, int|float|string|null>  $fares  by the name of the stop
     * @return list<array<string, mixed>>
     */
    private function stops(array $fares): array
    {
        return array_map(
            fn (string $name, int|float|string|null $fare, int $index): array => ['order' => $index + 1, 'name' => $name, 'lat' => 31.45, 'lng' => 34.39, 'fare_ils' => $fare],
            array_keys($fares),
            $fares,
            range(0, count($fares) - 1),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $stops
     */
    private function fromStart(array $stops, string $name): int|float
    {
        return array_column($stops, 'fare_from_start', 'name')[$name];
    }
}
