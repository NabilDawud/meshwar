<?php

namespace Tests\Feature;

use App\Models\TripRating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * A list must not get slower for the people who use the app the most.
 */
class SteadyListsTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['rider', '/api/rider/history'])]
    #[TestWith(['rider', '/api/rider/history?page=1'])]
    #[TestWith(['rider', '/api/rider/bookings'])]
    #[TestWith(['rider', '/api/requests'])]
    #[TestWith(['rider', '/api/requests?page=1'])]
    #[TestWith(['driver', '/api/driver/history'])]
    #[TestWith(['driver', '/api/driver/history?page=1'])]
    #[TestWith(['driver', '/api/driver/manifest'])]
    #[TestWith(['driver', '/api/requests'])]
    #[TestWith(['driver', '/api/requests?page=1'])]
    public function test_more_trips_and_requests_need_no_more_database_queries(string $role, string $address): void
    {
        $people = ['rider' => $this->createRider(), 'driver' => $this->createDriver()];
        $this->addTripsAndRequests($people['rider'], $people['driver'], 2);
        $this->queriesFor($people[$role], $address);
        $withFew = $this->queriesFor($people[$role], $address);

        $this->addTripsAndRequests($people['rider'], $people['driver'], 4);
        $withMany = $this->queriesFor($people[$role], $address);

        $this->assertSame($withFew, $withMany);
    }

    #[TestWith(['rider', '/api/rider/history?page=1&per_page=5'])]
    #[TestWith(['driver', '/api/driver/history?page=1&per_page=5'])]
    public function test_a_page_of_the_history_reads_only_its_own_trips(string $role, string $address): void
    {
        $people = ['rider' => $this->createRider(), 'driver' => $this->createDriver()];
        $this->addTripsAndRequests($people['rider'], $people['driver'], 6);
        $read = 0;
        foreach (['App\Models\Booking', 'App\Models\SpecialRequest'] as $trip) {
            $trip::retrieved(function () use (&$read): void {
                $read++;
            });
        }

        $page = $this->actingAs($people[$role])->getJson($address);

        $page->assertOk()->assertJsonCount(5, 'trips')->assertJsonPath('total', 12)->assertJsonPath('last_page', 3);
        $this->assertSame(5, $read);
    }

    public function test_the_pages_of_the_history_hold_every_trip_once_and_the_newest_first(): void
    {
        $rider = $this->createRider();
        $driver = $this->createDriver();
        $this->addTripsAndRequests($rider, $driver, 4);

        $pages = array_map(fn (int $page) => $this->actingAs($rider)->getJson("/api/rider/history?page={$page}&per_page=3"), [1, 2, 3]);

        $trips = collect($pages)->flatMap(fn ($page): array => $page->json('trips'));
        $this->assertCount(8, $trips);
        $this->assertCount(8, $trips->unique(fn (array $trip): string => $trip['trip_type'].$trip['id']));
        $this->assertSame($trips->pluck('completed_at')->sortDesc()->values()->all(), $trips->pluck('completed_at')->all());
        $pages[2]->assertJsonPath('total_trips', 8);
        $this->assertEquals(4 * 12 + 4 * 40, $pages[2]->json('total_spent_ils'));
    }

    private function queriesFor(User $user, string $address): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($user->fresh())->getJson($address)->assertOk();

        return count(DB::getQueryLog());
    }

    /**
     * For each number: a finished booking and special trip, both rated, a booking for today and an open request with two offers.
     */
    private function addTripsAndRequests(User $rider, User $driver, int $count): void
    {
        $route = $driver->driverRoutes()->first() ?? $this->createRoute($driver);

        foreach (range(1, $count) as $number) {
            $this->travel(1)->minutes();
            $booking = $this->createBooking($rider, $route, ['status' => 'completed']);
            $this->createBooking($rider, $route);

            $this->travel(1)->minutes();
            $special = $this->createSpecialRequest($rider);
            $this->createOffer($special, $driver, 'accepted');
            $special->update(['status' => 'completed']);

            $open = $this->createSpecialRequest($rider);
            $this->createOffer($open, $driver);
            $this->createOffer($open, $this->createDriver())->messages()->create(['sender_id' => $rider->id, 'message' => 'مرحباً']);

            foreach (['booking_id' => $booking->id, 'special_request_id' => $special->id] as $trip => $id) {
                TripRating::create(['rider_id' => $rider->id, 'driver_id' => $driver->id, $trip => $id, 'rating' => 5]);
            }
        }
    }
}
