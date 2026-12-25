<?php

namespace Tests;

use App\Models\Booking;
use App\Models\DemoMode;
use App\Models\DriverRoute;
use App\Models\SpecialOffer;
use App\Models\SpecialRequest;
use App\Models\User;
use App\Models\Vehicle;

trait CreatesTransitData
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createRider(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'rider', 'phone' => '0599000001', ...$attributes]);
    }

    protected function createAdmin(): User
    {
        $admin = $this->createRider(['name' => 'المدير', 'google_id' => 'google-admin']);
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    protected function turnDemoOn(): void
    {
        DemoMode::query()->update(['is_on' => true]);
    }

    /**
     * @param  array<string, mixed>  $vehicle
     */
    protected function createDriver(array $vehicle = []): User
    {
        $driver = User::factory()->create(['role' => 'driver', 'phone' => '0599000002']);

        Vehicle::create([
            'driver_id' => $driver->id,
            'type' => 'car',
            'seat_count' => 7,
            'license_plate' => 'غزة - 1234',
            'status' => 'active',
            'photos' => [],
            ...$vehicle,
        ]);

        return $driver;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createRoute(User $driver, array $attributes = []): DriverRoute
    {
        return DriverRoute::create([
            'driver_id' => $driver->id,
            'name' => 'دير البلح <-> ميناء غزة',
            'start_point' => 'دير البلح',
            'first_trip_time' => '07:00',
            'status' => 'on_route',
            'is_active' => true,
            'stops' => [
                ['order' => 1, 'name' => 'دير البلح', 'lat' => 31.4170, 'lng' => 34.3500, 'fare_ils' => 0],
                ['order' => 2, 'name' => 'دوار النصيرات', 'lat' => 31.4485, 'lng' => 34.3912, 'fare_ils' => 5],
                ['order' => 3, 'name' => 'ميناء غزة', 'lat' => 31.5270, 'lng' => 34.4330, 'fare_ils' => 12],
            ],
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createBooking(User $rider, DriverRoute $route, array $attributes = []): Booking
    {
        return Booking::create([
            'rider_id' => $rider->id,
            'route_id' => $route->id,
            'travel_date' => today(),
            'seats' => 1,
            'pickup_stop' => 'دير البلح',
            'dropoff_stop' => 'ميناء غزة',
            'fare_ils' => 12,
            'status' => 'confirmed',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createSpecialRequest(User $rider, array $attributes = []): SpecialRequest
    {
        return SpecialRequest::create([
            'rider_id' => $rider->id,
            'origin_name' => 'دير البلح',
            'destination_name' => 'ميناء غزة',
            'departure_date' => today(),
            'departure_window' => 'صباحاً',
            'seats_needed' => 2,
            'status' => 'open',
            ...$attributes,
        ]);
    }

    protected function createOffer(SpecialRequest $request, User $driver, string $status = 'pending'): SpecialOffer
    {
        $offer = SpecialOffer::create([
            'request_id' => $request->id,
            'driver_id' => $driver->id,
            'price_ils' => 40,
            'status' => $status,
        ]);

        if ($status === 'accepted') {
            $request->update(['status' => 'accepted', 'accepted_offer_id' => $offer->id]);
        }

        return $offer;
    }
}
