<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * Phones load these lists again and again on weak internet, so each has an agreed size. The project plan allows 10 KB for one refresh.
 */
class ListSizeTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    /**
     * Before the server compresses it, which makes it several times smaller.
     */
    private const int LIST_LIMIT = 24 * 1024;

    private const int REFRESH_LIMIT = 6 * 1024;

    public function test_full_page_of_vehicles_stays_within_the_agreed_size(): void
    {
        $this->createVehiclesWithPhotos(12);

        $list = $this->get('/api/rides/active-vehicles?page=1');

        $list->assertOk()->assertJsonCount(10, 'vehicles');
        $this->assertLessThan(self::LIST_LIMIT, strlen((string) $list->getContent()));
        $this->assertStringStartsWith('/photos/', $list->json('vehicles.0.photo'));
    }

    public function test_refresh_carries_only_position_status_and_free_seats(): void
    {
        $this->createVehiclesWithPhotos(12);

        $refresh = $this->get('/api/rides/active-vehicles?page=1&live_only=1');

        $refresh->assertOk()->assertJsonCount(10, 'vehicles');
        $this->assertLessThan(self::REFRESH_LIMIT, strlen((string) $refresh->getContent()));
        $this->assertSame(['ok', 'version', 'vehicles'], array_keys($refresh->json()));
        $this->assertSame([
            'vehicle_id', 'free_seats', 'status', 'status_arabic', 'is_trip_active', 'active_direction', 'active_direction_arabic', 'direction_match',
            'direction_match_arabic', 'last_latitude', 'last_longitude', 'last_landmark', 'last_position_at', 'position_age_minutes', 'position_age_arabic',
        ], array_keys($refresh->json('vehicles.0')));
    }

    public function test_no_list_carries_a_photo_as_text(): void
    {
        $driver = $this->createVehiclesWithPhotos(1);
        $rider = $this->createRider();
        $this->createBooking($rider, $driver->driverRoutes()->first());

        foreach (['/api/rides/active-vehicles', '/api/routes/graph', '/api/rider/bookings', '/bookings'] as $address) {
            $response = $this->actingAs($rider)->get($address);

            $response->assertOk();
            $this->assertStringNotContainsString('data:image', (string) $response->getContent(), $address);
        }
    }

    /**
     * Saved the way a driver does it, with four photos of about 100 KB each and a route with eight stops.
     */
    private function createVehiclesWithPhotos(int $count): User
    {
        $stops = array_map(fn (int $order): array => [
            'order' => $order, 'name' => "مفترق دير البلح رقم {$order}", 'lat' => 31.41702, 'lng' => 34.35013, 'fare_ils' => $order,
        ], range(1, 8));

        foreach (range(1, $count) as $number) {
            $driver = User::factory()->create(['role' => 'driver', 'name' => "السائق محمد عبد الله {$number}"]);
            $photos = array_map(fn (int $photo): string => 'data:image/png;base64,'.base64_encode($this->picture($number * 10 + $photo)), range(1, 4));
            $this->actingAs($driver)->postJson('/api/driver/vehicle', ['type' => 'car', 'seat_count' => 7, 'license_plate' => "غزة - {$number}", 'photos' => $photos])->assertOk();
            $this->createRoute($driver, [
                'stops' => $stops,
                'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_landmark' => 'مفترق دير البلح', 'last_position_at' => now(), 'is_trip_active' => true,
            ]);
        }

        $this->assertSame($count, Vehicle::query()->count());

        return $driver;
    }

    private function picture(int $number): string
    {
        $small = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAQAAAADCAIAAAA7ljmRAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFElEQVQImWMU6WligAEmBiSAwgEAKhgBKFTKyu4AAAAASUVORK5CYII=');

        return $small.str_repeat(chr($number), 100 * 1024);
    }
}
