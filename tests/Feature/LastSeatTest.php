<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\GazaTime;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Date;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * Two programs book at the same moment, so what this test saves must be visible to both. Other tests keep it to themselves.
 */
class LastSeatTest extends TestCase
{
    use CreatesTransitData;
    use DatabaseMigrations;

    protected function setUp(): void
    {
        if (Env::get('DB_CONNECTION') !== 'mysql') {
            $this->markTestSkipped('Only MySQL makes one booking wait for another. GitHub runs this test on it.');
        }

        parent::setUp();
    }

    public function test_two_riders_who_book_the_last_seat_at_the_same_moment_get_one_seat(): void
    {
        $route = $this->createRoute($this->createDriver(['seat_count' => 1]));
        $riders = [$this->createRider(), $this->createRider(['phone' => '0599000003'])];

        $statuses = Concurrency::driver('process')->run(array_map(
            fn (User $rider): \Closure => $this->bookingBy($rider->id, $route->id, now()->toDateTimeString()),
            $riders,
        ));

        sort($statuses);
        $this->assertSame([201, 422], $statuses);
        $this->assertSame(1, Booking::sole()->seats);
    }

    /**
     * A booking in a program of its own. It takes a second between counting the free seats and saving the booking, so the
     * other one always arrives in the middle of it.
     *
     * @return \Closure(): int
     */
    private function bookingBy(int $riderId, int $routeId, string $now): \Closure
    {
        return static function () use ($riderId, $routeId, $now): int {
            Date::setTestNow($now);
            Booking::creating(static fn () => usleep(1_000_000));
            Auth::setUser(User::findOrFail($riderId));

            return app(Kernel::class)->handle(Request::create('/api/bookings', 'POST', [
                'route_id' => $routeId,
                'travel_date' => GazaTime::today()->toDateString(),
                'seats' => 1,
            ]))->getStatusCode();
        };
    }
}
