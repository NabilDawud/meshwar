<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\LocationShare;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class LocationPrivacyTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_map_and_list_show_the_real_position_of_a_vehicle_on_a_live_trip(): void
    {
        $this->createRoute($this->createDriver(), $this->livePosition());

        $this->getJson('/api/rides/map-pins')->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('pins.0.lat', 31.4455)
            ->assertJsonPath('pins.0.lng', 34.3911)
            ->assertJsonPath('pins.0.last_landmark', 'دوار النصيرات');
        $this->getJson('/api/rides/active-vehicles')->assertOk()
            ->assertJsonPath('vehicles.0.is_trip_active', true)
            ->assertJsonPath('vehicles.0.last_latitude', 31.4455)
            ->assertJsonPath('vehicles.0.last_landmark', 'دوار النصيرات');
    }

    #[TestWith([['is_trip_active' => false], 0])]
    #[TestWith([['last_latitude' => null, 'last_longitude' => null], 0])]
    #[TestWith([[], 121])]
    public function test_no_position_is_shown_without_a_live_trip(array $changes, int $minutesLater): void
    {
        $route = $this->createRoute($this->createDriver(), $this->livePosition($changes));
        $rider = $this->createRider();
        $this->createBooking($rider, $route);
        $this->travel($minutesLater)->minutes();

        $this->getJson('/api/rides/map-pins')->assertOk()->assertJsonPath('count', 0);
        $this->getJson('/api/rides/active-vehicles')->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('vehicles.0.is_trip_active', false)
            ->assertJsonPath('vehicles.0.last_latitude', null)
            ->assertJsonPath('vehicles.0.last_longitude', null)
            ->assertJsonPath('vehicles.0.last_landmark', null)
            ->assertJsonPath('vehicles.0.last_position_at', null);
        $this->actingAs($rider)->getJson('/api/rider/bookings')->assertOk()
            ->assertJsonPath('bookings.0.route.is_trip_active', false)
            ->assertJsonPath('bookings.0.route.last_landmark', null)
            ->assertJsonPath('bookings.0.route.last_position_at', null);
    }

    #[TestWith([['is_trip_active' => false]])]
    #[TestWith([['is_trip_active' => false, 'lat' => 31.4170, 'lng' => 34.3510]])]
    public function test_ending_a_trip_deletes_the_last_position(array $sent): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, $this->livePosition());

        $response = $this->actingAs($driver)->postJson('/api/driver/position', $sent);

        $response->assertOk()->assertJsonPath('position', null);
        $this->assertDatabaseHas('driver_routes', ['id' => $route->id, ...$this->noPosition()]);
    }

    public function test_changing_the_main_route_ends_the_trip_on_the_old_one(): void
    {
        $driver = $this->createDriver();
        $oldRoute = $this->createRoute($driver, $this->livePosition());
        $newRoute = $this->createRoute($driver, ['is_active' => false]);

        $response = $this->actingAs($driver)->postJson("/api/driver/routes/{$newRoute->id}/primary");

        $response->assertOk();
        $this->assertDatabaseHas('driver_routes', ['id' => $oldRoute->id, ...$this->noPosition()]);
    }

    public function test_clean_up_deletes_the_position_of_finished_and_silent_trips_only(): void
    {
        $driver = $this->createDriver();
        $live = $this->createRoute($driver, $this->livePosition(['last_position_at' => now()->subMinutes(119)]));
        $silent = $this->createRoute($driver, $this->livePosition(['last_position_at' => now()->subMinutes(121)]));
        $finished = $this->createRoute($driver, $this->livePosition(['is_trip_active' => false]));

        $this->artisan('meshwar:forget-locations')->assertSuccessful();

        $this->assertDatabaseHas('driver_routes', ['id' => $live->id, 'is_trip_active' => true, 'last_latitude' => 31.4455]);
        $this->assertDatabaseHas('driver_routes', ['id' => $silent->id, ...$this->noPosition()]);
        $this->assertDatabaseHas('driver_routes', ['id' => $finished->id, ...$this->noPosition()]);
    }

    public function test_clean_up_ends_expired_shares_and_deletes_their_coordinates(): void
    {
        $running = $this->createShare();
        $expired = $this->createShare(['expires_at' => now()->subMinute()]);

        $this->artisan('meshwar:forget-locations')->assertSuccessful();

        $this->assertDatabaseHas('location_shares', ['id' => $running->id, 'status' => 'active', 'last_latitude' => 31.4455]);
        $this->assertDatabaseHas('location_shares', ['id' => $expired->id, 'status' => 'ended', 'last_latitude' => null, 'last_longitude' => null]);
    }

    public function test_clean_up_runs_every_five_minutes(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'meshwar:forget-locations'));

        $this->assertSame('*/5 * * * *', $event->expression);
    }

    #[TestWith([['status' => 'requested', 'expires_at' => '2026-01-01 08:00:00']])]
    #[TestWith([['status' => 'active']])]
    #[TestWith([['status' => 'active', 'expires_at' => '2026-01-01 08:00:00']])]
    #[TestWith([['status' => 'ended']])]
    #[TestWith([['status' => 'rejected']])]
    public function test_rider_cannot_accept_a_request_that_is_no_longer_waiting(array $changes): void
    {
        $share = $this->createShare($changes);
        $before = $share->fresh()->getRawOriginal();

        $response = $this->actingAs($share->rider)->postJson("/api/location-shares/{$share->id}/respond", ['action' => 'accept']);

        $response->assertUnprocessable()->assertJsonStructure(['error']);
        $this->assertSame($before, $share->fresh()->getRawOriginal());
        $this->assertSame(0, $share->driver->notifications()->count());
    }

    #[TestWith(['requested'])]
    #[TestWith(['active'])]
    public function test_driver_cannot_ask_again_while_a_request_or_share_is_running(string $status): void
    {
        $share = $this->createShare(['status' => $status]);

        $response = $this->actingAs($share->driver)->postJson('/api/location-shares/request', ['booking_id' => $share->booking_id]);

        $response->assertUnprocessable()->assertJsonStructure(['error']);
        $this->assertSame($status, $share->fresh()->status);
        $this->assertSame(0, $share->rider->notifications()->count());
    }

    public function test_driver_can_ask_only_once_every_five_minutes(): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($driver));

        $this->actingAs($driver)->postJson('/api/location-shares/request', ['booking_id' => $booking->id])->assertOk();
        $booking->locationShare()->update(['status' => 'rejected']);

        $this->postJson('/api/location-shares/request', ['booking_id' => $booking->id])->assertTooManyRequests()->assertJsonStructure(['error']);
        $this->assertSame(1, $rider->notifications()->count());

        $this->travel(5)->minutes();
        $this->postJson('/api/location-shares/request', ['booking_id' => $booking->id])->assertOk();
        $this->assertSame(2, $rider->notifications()->count());
    }

    public function test_driver_can_ask_again_after_a_share_expires_and_never_sees_the_old_position(): void
    {
        $share = $this->createShare(['expires_at' => now()->subMinute()]);

        $this->actingAs($share->driver)->getJson('/api/driver/manifest')->assertOk()
            ->assertJsonPath('manifest.0.location_share.status', 'ended')
            ->assertJsonPath('manifest.0.location_share.is_active', false)
            ->assertJsonPath('manifest.0.location_share.last_latitude', null);
        $this->postJson('/api/location-shares/request', ['booking_id' => $share->booking_id])->assertOk();
        $this->actingAs($share->rider)->postJson("/api/location-shares/{$share->id}/respond", ['action' => 'accept'])->assertOk();

        $this->actingAs($share->driver)->getJson('/api/driver/manifest')->assertOk()
            ->assertJsonPath('manifest.0.location_share.is_active', true)
            ->assertJsonPath('manifest.0.location_share.last_latitude', null);
    }

    public function test_riders_page_holds_no_position_that_could_be_sent_in_place_of_the_real_one(): void
    {
        // At second 31 or 34, a time like 12:29:31.000000Z on the page would look like a position
        $this->travelTo(now()->startOfMinute());
        $share = $this->createShare(['status' => 'requested']);

        $page = $this->actingAs($share->rider)->get(route('rider.bookings'))->assertOk();

        $this->assertDoesNotMatchRegularExpression('/\b3[14]\.\d{3,}/', $page->getContent());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function livePosition(array $changes = []): array
    {
        return [
            'is_trip_active' => true,
            'last_latitude' => 31.4455,
            'last_longitude' => 34.3911,
            'last_landmark' => 'دوار النصيرات',
            'last_position_at' => now(),
            ...$changes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function noPosition(): array
    {
        return ['is_trip_active' => false, 'last_latitude' => null, 'last_longitude' => null, 'last_landmark' => null, 'last_position_at' => null];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function createShare(array $changes = []): LocationShare
    {
        $booking = Booking::first() ?? $this->createBooking($this->createRider(), $this->createRoute($this->createDriver()));

        return LocationShare::create([
            'booking_id' => $booking->id,
            'rider_id' => $booking->rider_id,
            'driver_id' => $booking->route->driver_id,
            'status' => 'active',
            'last_latitude' => 31.4455,
            'last_longitude' => 34.3911,
            'last_shared_at' => now(),
            'expires_at' => now()->addMinutes(15),
            ...$changes,
        ]);
    }
}
