<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_demo_loader_adds_nothing_in_production_and_lets_the_site_start(): void
    {
        $this->app['env'] = 'production';

        $command = $this->artisan('db:seed', ['--force' => true]);

        $command->expectsOutputToContain('Demo data is never loaded in production.')->assertSuccessful()->run();
        $this->assertDatabaseEmpty('users');
    }

    public function test_trip_simulator_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $command = $this->artisan('meshwar:simulate', ['--vehicles' => 1, '--bookings' => 1, '--requests' => 1]);

        $command->expectsOutputToContain('The trip simulator never runs in production.')->assertFailed()->run();
        $this->assertDatabaseEmpty('users');
    }

    public function test_migration_removes_everything_the_demo_loader_created(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->removeDemoAccounts();

        foreach (['users', 'vehicles', 'driver_routes', 'bookings', 'special_requests', 'special_offers', 'chat_messages', 'trip_ratings'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    public function test_migration_removes_everything_the_trip_simulator_created(): void
    {
        $this->artisan('meshwar:simulate', ['--vehicles' => 4, '--bookings' => 4, '--requests' => 3])->assertSuccessful()->run();

        $this->removeDemoAccounts();

        foreach (['users', 'vehicles', 'driver_routes', 'bookings', 'location_shares', 'special_requests', 'trip_ratings'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    #[TestWith(['/auth/google/mock?role=driver'])]
    #[TestWith(['/auth/google/mock?role=rider'])]
    #[TestWith(['/auth/google/mock?role=new'])]
    #[TestWith(['/api/qa-login?role=driver'])]
    #[TestWith(['/api/qa-login?role=rider'])]
    public function test_migration_removes_accounts_made_by_demo_and_qa_sign_in(string $address): void
    {
        config(['app.qa_mode' => '1']);
        $this->get($address);
        $demo = User::sole();
        DB::table('sessions')->insert(['id' => 'demo-session', 'user_id' => $demo->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->createNotification($demo);

        $this->removeDemoAccounts();

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('sessions');
        $this->assertDatabaseEmpty('notifications');
    }

    #[TestWith(['rider@gmail.com', '109876543210987654321'])]
    #[TestWith(['driver@meshwar.local', '109876543210987654321'])]
    #[TestWith(['driver@meshwar.local', null])]
    #[TestWith(['driver.sim.1@meshwar.local', '109876543210987654321'])]
    #[TestWith(['driver.sim.1.real@meshwar.local', null])]
    #[TestWith(['rider@gmail.com', 'seed-rider-google-1'])]
    #[TestWith(['rider@gmail.com', 'mock-google-of-someone-else'])]
    #[TestWith(['rider@gmail.com', null])]
    public function test_migration_keeps_an_account_without_the_exact_marks_of_a_demo_account(string $email, ?string $googleId): void
    {
        $this->createRider(['email' => $email, 'google_id' => $googleId]);

        $this->removeDemoAccounts();

        $this->assertDatabaseHas('users', ['email' => $email, 'google_id' => $googleId]);
    }

    public function test_migration_keeps_real_people_with_their_cars_trips_and_ratings(): void
    {
        $this->seed(DatabaseSeeder::class);
        $rider = $this->createRider(['google_id' => '100000000000000000001']);
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $booking = $this->createBooking($rider, $route, ['status' => 'completed']);
        $rating = $booking->rating()->create(['rider_id' => $rider->id, 'driver_id' => $driver->id, 'rating' => 5]);
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $driver, 'accepted');
        $this->createNotification($rider);

        $this->removeDemoAccounts();

        $this->assertSame([$rider->id, $driver->id], User::orderBy('id')->pluck('id')->all());
        $this->assertModelExists($driver->vehicle);
        $this->assertModelExists($route);
        $this->assertModelExists($booking);
        $this->assertModelExists($rating);
        $this->assertSame('accepted', $request->fresh()->status);
        $this->assertSame($offer->id, $request->fresh()->accepted_offer_id);
        $this->assertDatabaseCount('notifications', 1);
    }

    /**
     * MySQL refused this when the rider was deleted before the booking's driver. SQLite, the default for tests, never does.
     */
    public function test_migration_removes_a_demo_rider_who_rated_a_booking_with_a_newer_driver(): void
    {
        $email = 'demo-rider@meshwar.local';
        $demoRider = $this->createRider(['email' => $email, 'google_id' => 'mock-google-'.md5($email)]);
        $realDriver = $this->createDriver();
        $booking = $this->createBooking($demoRider, $this->createRoute($realDriver), ['status' => 'completed']);
        $rating = $booking->rating()->create(['rider_id' => $demoRider->id, 'driver_id' => $realDriver->id, 'rating' => 1]);

        $this->removeDemoAccounts();

        $this->assertSame([$realDriver->id], User::pluck('id')->all());
        $this->assertModelMissing($booking);
        $this->assertModelMissing($rating);
    }

    public function test_migration_removes_a_real_riders_booking_on_the_demo_car_only(): void
    {
        $this->seed(DatabaseSeeder::class);
        $demoDriver = User::firstWhere('google_id', 'seed-driver-google-1');
        $rider = $this->createRider();
        $onDemoCar = $this->createBooking($rider, $demoDriver->driverRoute);
        $onRealCar = $this->createBooking($rider, $this->createRoute($this->createDriver()));

        $this->removeDemoAccounts();

        $this->assertModelExists($rider);
        $this->assertModelMissing($onDemoCar);
        $this->assertModelExists($onRealCar);
    }

    public function test_migration_reopens_a_real_riders_request_that_a_demo_driver_had_won(): void
    {
        $this->seed(DatabaseSeeder::class);
        $demoDriver = User::firstWhere('google_id', 'seed-driver-google-1');
        $request = $this->createSpecialRequest($this->createRider());
        $realOffer = $this->createOffer($request, $this->createDriver(), 'rejected');
        $this->createOffer($request, $demoDriver, 'accepted');

        $this->removeDemoAccounts();

        $this->assertSame('open', $request->fresh()->status);
        $this->assertNull($request->fresh()->accepted_offer_id);
        $this->assertSame('pending', $realOffer->fresh()->status);
    }

    public function test_migration_keeps_a_finished_request_that_a_demo_driver_had_won(): void
    {
        $this->seed(DatabaseSeeder::class);
        $demoDriver = User::firstWhere('google_id', 'seed-driver-google-1');
        $request = $this->createSpecialRequest($this->createRider());
        $this->createOffer($request, $demoDriver, 'accepted');
        $request->update(['status' => 'completed']);

        $this->removeDemoAccounts();

        $this->assertSame('completed', $request->fresh()->status);
        $this->assertNull($request->fresh()->accepted_offer_id);
    }

    private function removeDemoAccounts(): void
    {
        (require database_path('migrations/2026_12_25_120000_remove_demo_accounts.php'))->up();
    }

    private function createNotification(User $user): void
    {
        DB::table('notifications')->insert([
            'id' => Str::uuid()->toString(),
            'type' => 'test',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => '{}',
        ]);
    }
}
