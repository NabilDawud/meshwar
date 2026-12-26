<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\LocationShare;
use App\Models\SpecialRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class RiderCancellingTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_cancelling_a_booking_frees_the_seats_and_tells_the_driver_once(): void
    {
        $driver = $this->createDriver(['seat_count' => 4]);
        $rider = $this->createRider(['name' => 'سمر']);
        $booking = $this->createBooking($rider, $this->createRoute($driver), ['seats' => 3]);
        $share = LocationShare::create(['booking_id' => $booking->id, 'rider_id' => $rider->id, 'driver_id' => $driver->id, 'status' => 'active', 'last_latitude' => 31.4, 'last_longitude' => 34.3, 'expires_at' => now()->addMinutes(10)]);

        $first = $this->actingAs($rider)->postJson("/api/bookings/{$booking->id}/cancel");
        $again = $this->actingAs($rider)->postJson("/api/bookings/{$booking->id}/cancel");

        $first->assertOk()->assertJsonPath('booking.status', 'cancelled_by_rider')->assertJsonPath('booking.can_cancel', false);
        $again->assertOk();
        $this->assertSame('cancelled_by_rider', $booking->fresh()->status);
        $this->assertSame(['ended', null], [$share->fresh()->status, $share->fresh()->last_latitude]);
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 4);
        $notice = $driver->notifications()->sole()->data;
        $this->assertStringContainsString('سمر', $notice['message']);
        $this->assertSame('/driver/manifest?date=2027-01-02', $notice['action_url']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[TestWith([['status' => 'boarded'], 'صعدت إلى المركبة، فلا يمكن إلغاء الحجز الآن.'])]
    #[TestWith([['status' => 'completed'], 'انتهت هذه الرحلة، فلا يمكن إلغاء الحجز.'])]
    #[TestWith([['status' => 'cancelled_by_driver'], 'هذا الحجز ملغي من قبل.'])]
    #[TestWith([['travel_date' => '2027-01-01'], 'مضى يوم هذه الرحلة، فلا يمكن إلغاء الحجز.'])]
    public function test_rider_reads_why_it_is_too_late_to_cancel_a_booking(array $attributes, string $reason): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($driver), $attributes);

        $response = $this->actingAs($rider)->postJson("/api/bookings/{$booking->id}/cancel");

        $response->assertUnprocessable()->assertJsonPath('error', $reason);
        $this->assertSame($attributes['status'] ?? 'confirmed', $booking->fresh()->status);
        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_nobody_else_can_cancel_a_riders_booking_or_request(): void
    {
        $driver = $this->createDriver();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($driver));
        $request = $this->createSpecialRequest($booking->rider);

        $this->postJson("/api/bookings/{$booking->id}/cancel")->assertUnauthorized();
        $this->postJson("/api/requests/{$request->id}/cancel")->assertUnauthorized();
        foreach ([$this->createRider(), $driver] as $stranger) {
            $this->actingAs($stranger)->postJson("/api/bookings/{$booking->id}/cancel")->assertForbidden();
            $this->actingAs($stranger)->postJson("/api/requests/{$request->id}/cancel")->assertForbidden();
        }

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('open', $request->fresh()->status);
    }

    /**
     * Both press at the same moment: the driver's page has read the booking when the rider's cancelling is saved.
     */
    #[TestWith(['confirm'])]
    #[TestWith(['cancel'])]
    public function test_driver_cannot_overwrite_a_booking_cancelled_a_moment_ago(string $step): void
    {
        $driver = $this->createDriver();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($driver));
        Booking::retrieved(fn () => DB::table('bookings')->update(['status' => 'cancelled_by_rider']));

        $response = $this->actingAs($driver)->postJson("/api/driver/bookings/{$booking->id}/{$step}");

        $response->assertUnprocessable();
        $this->assertSame('cancelled_by_rider', DB::table('bookings')->value('status'));
        $this->assertSame(0, $booking->rider->notifications()->count());
    }

    public function test_cancelling_an_open_request_tells_the_drivers_who_made_an_offer(): void
    {
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider);
        $waiting = $this->createDriver();
        $offer = $this->createOffer($request, $waiting);
        $uninvolved = $this->createDriver();

        $response = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/cancel");

        $response->assertOk()->assertJsonPath('request.status', 'cancelled')->assertJsonPath('request.can_cancel', false);
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertSame('rejected', $offer->fresh()->status);
        $this->assertSame(1, $waiting->notifications()->count());
        $this->assertSame(0, $uninvolved->notifications()->count());
        $this->actingAs($uninvolved)->getJson('/api/requests')->assertJsonMissing(['id' => $request->id]);
        $this->actingAs($uninvolved)->postJson("/api/requests/{$request->id}/offers", ['price_ils' => 30])->assertUnprocessable();
    }

    public function test_cancelling_an_agreed_special_trip_tells_the_driver_and_hides_the_phone_again(): void
    {
        $rider = $this->createRider(['phone' => '0599777666']);
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($rider);
        $this->createOffer($request, $driver, 'accepted');

        $response = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/cancel");

        $response->assertOk();
        $this->assertSame(['cancelled', null], [$request->fresh()->status, $request->fresh()->accepted_offer_id]);
        $this->assertStringContainsString($rider->name, $driver->notifications()->sole()->data['message']);
        $this->actingAs($driver)->getJson("/api/requests/{$request->id}")->assertOk()->assertJsonPath('request.rider_phone', null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[TestWith([['status' => 'completed'], 'انتهى هذا المشوار، فلا يمكن إلغاؤه.'])]
    #[TestWith([['departure_date' => '2027-01-01'], 'مضى يوم هذا المشوار، فلا يمكن إلغاؤه.'])]
    public function test_rider_reads_why_it_is_too_late_to_cancel_a_request(array $attributes, string $reason): void
    {
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider, $attributes);

        $response = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/cancel");

        $response->assertUnprocessable()->assertJsonPath('error', $reason);
        $this->assertSame($attributes['status'] ?? 'open', $request->fresh()->status);
    }

    public function test_an_offer_cannot_be_accepted_on_a_request_cancelled_a_moment_ago(): void
    {
        $rider = $this->createRider();
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $driver);
        SpecialRequest::retrieved(fn () => DB::table('special_requests')->update(['status' => 'cancelled']));

        $response = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/offers/{$offer->id}/accept", ['price_ils' => 40]);

        $response->assertUnprocessable();
        $this->assertSame('cancelled', DB::table('special_requests')->value('status'));
        $this->assertSame('pending', $offer->fresh()->status);
        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_the_riders_list_says_which_bookings_can_still_be_cancelled(): void
    {
        $rider = $this->createRider();
        $route = $this->createRoute($this->createDriver());
        $this->createBooking($rider, $route, ['travel_date' => '2027-01-01', 'created_at' => now()->subMinutes(3)]);
        $this->travel(1)->minutes();
        $this->createBooking($rider, $route);

        $response = $this->actingAs($rider)->getJson('/api/rider/bookings');

        $response->assertOk()->assertJsonPath('bookings.0.can_cancel', true)->assertJsonPath('bookings.1.can_cancel', false);
    }

    public function test_rider_sees_the_line_of_a_coming_booking_only(): void
    {
        $rider = $this->createRider();
        $route = $this->createRoute($this->createDriver());
        $this->createBooking($rider, $route, ['status' => 'completed']);
        $this->travel(1)->minutes();
        $this->createBooking($rider, $route);

        $response = $this->actingAs($rider)->getJson('/api/rider/bookings');

        $response->assertOk()
            ->assertJsonPath('bookings.0.route.is_two_way', true)
            ->assertJsonPath('bookings.0.route.active_direction', 'outbound')
            ->assertJsonPath('bookings.0.route.stops.*.name', ['دير البلح', 'دوار النصيرات', 'ميناء غزة'])
            ->assertJsonMissingPath('bookings.0.route.stops.0.lat')
            ->assertJsonPath('bookings.1.route.stops', []);
    }
}
