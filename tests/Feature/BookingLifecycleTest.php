<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_fare_sent_by_the_phone_is_ignored(): void
    {
        $route = $this->createRoute($this->createDriver());

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', [
            'route_id' => $route->id,
            'seats' => 2,
            'pickup_stop' => 'دوار النصيرات',
            'dropoff_stop' => 'ميناء غزة',
            'fare_ils' => 0.01,
        ]);

        $response->assertCreated();
        $this->assertSame('14.00', Booking::sole()->fare_ils);
    }

    public function test_booking_goes_from_confirmed_to_boarded_to_completed(): void
    {
        $driver = $this->createDriver();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($driver));

        $this->actingAs($driver)->postJson("/api/driver/bookings/{$booking->id}/confirm")->assertOk();
        $this->assertSame('boarded', $booking->fresh()->status);

        $this->postJson("/api/bookings/{$booking->id}/complete")->assertOk();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame('12.00', $booking->fresh()->fare_ils);
    }

    #[TestWith(['driver/bookings/{id}/confirm', 'boarded'])]
    #[TestWith(['driver/bookings/{id}/confirm', 'completed'])]
    #[TestWith(['driver/bookings/{id}/confirm', 'cancelled_by_driver'])]
    #[TestWith(['driver/bookings/{id}/confirm', 'cancelled_by_rider'])]
    #[TestWith(['bookings/{id}/complete', 'confirmed'])]
    #[TestWith(['bookings/{id}/complete', 'completed'])]
    #[TestWith(['bookings/{id}/complete', 'cancelled_by_driver'])]
    #[TestWith(['bookings/{id}/complete', 'cancelled_by_rider'])]
    #[TestWith(['driver/bookings/{id}/cancel', 'boarded'])]
    #[TestWith(['driver/bookings/{id}/cancel', 'completed'])]
    #[TestWith(['driver/bookings/{id}/cancel', 'cancelled_by_driver'])]
    #[TestWith(['driver/bookings/{id}/cancel', 'cancelled_by_rider'])]
    public function test_returns_422_when_the_booking_cannot_take_that_step(string $address, string $status): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($driver), ['status' => $status]);

        $response = $this->actingAs($driver)->postJson('/api/'.str_replace('{id}', (string) $booking->id, $address), ['fare_ils' => 500]);

        $response->assertUnprocessable()->assertJsonStructure(['error']);
        $this->assertSame($status, $booking->fresh()->status);
        $this->assertSame('12.00', $booking->fresh()->fare_ils);
        $this->assertSame(0, $rider->notifications()->count());
    }

    #[TestWith([1])]
    #[TestWith([-1])]
    public function test_driver_cannot_board_a_rider_on_another_day(int $days): void
    {
        $driver = $this->createDriver();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($driver), ['travel_date' => today()->addDays($days)]);

        $response = $this->actingAs($driver)->postJson("/api/driver/bookings/{$booking->id}/confirm");

        $response->assertUnprocessable()->assertJsonPath('error', 'يمكنك تأكيد الصعود في يوم الرحلة فقط.');
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_rider_cannot_complete_or_rate_a_trip_the_driver_has_not_completed(): void
    {
        $rider = $this->createRider();
        $booking = $this->createBooking($rider, $this->createRoute($this->createDriver()), ['status' => 'boarded']);

        $this->actingAs($rider)->postJson("/api/bookings/{$booking->id}/complete", ['fare_ils' => 0])->assertForbidden();
        $this->postJson('/api/trips/rate', ['trip_type' => 'line', 'trip_id' => $booking->id, 'rating' => 1])->assertUnprocessable();

        $this->assertSame('boarded', $booking->fresh()->status);
        $this->assertDatabaseEmpty('trip_ratings');
    }

    public function test_rider_cannot_complete_or_rate_a_special_trip_the_driver_has_not_completed(): void
    {
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider);
        $this->createOffer($request, $this->createDriver(), 'accepted');

        $this->actingAs($rider)->postJson("/api/requests/{$request->id}/complete")->assertForbidden();
        $this->postJson('/api/trips/rate', ['trip_type' => 'special', 'trip_id' => $request->id, 'rating' => 1])->assertUnprocessable();

        $this->assertSame('accepted', $request->fresh()->status);
        $this->assertDatabaseEmpty('trip_ratings');
    }

    public function test_driver_can_complete_a_special_trip_only_once_its_day_has_come(): void
    {
        $driver = $this->createDriver();
        $request = $this->createSpecialRequest($this->createRider(), ['departure_date' => today()->addDay()]);
        $this->createOffer($request, $driver, 'accepted');

        $this->actingAs($driver)->postJson("/api/requests/{$request->id}/complete")->assertUnprocessable();
        $this->assertSame('accepted', $request->fresh()->status);

        $this->travel(1)->days();
        $this->postJson("/api/requests/{$request->id}/complete")->assertOk();
        $this->assertSame('completed', $request->fresh()->status);
    }
}
