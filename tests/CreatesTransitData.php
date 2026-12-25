<?php

namespace Tests;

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
}
