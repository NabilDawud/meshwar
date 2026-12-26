<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\StreetPassenger;
use App\Models\User;
use App\Services\AccountSuspensionService;
use App\Services\GazaTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * A street passenger gets on without a booking. The driver keeps count of them on the phone, so every change is sent
 * under the key the phone gave the entry, with a revision that only goes up.
 */
class StreetPassengerTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string URL = '/api/driver/street-passengers';

    public function test_one_tap_takes_a_seat_on_every_screen(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 12]);
        $this->createBooking($this->createRider(), $driver->driverRoute, ['seats' => 2]);

        $response = $this->send($driver, ['seats' => 7]);

        $response->assertOk()->assertJsonPath('free_seats', 3)->assertJsonPath('warning', null);
        $this->get('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 3);
        $this->get('/api/rides/map-pins')->assertJsonPath('pins.0.free_seats', 3);
        $this->get('/api/driver/manifest')
            ->assertJsonPath('free_seats', 3)
            ->assertJsonPath('booked_seats', 2)
            ->assertJsonPath('street_seats', 7);
        $saved = StreetPassenger::sole();
        $this->assertSame([$driver->id, 7, 0, null, null, null, null], [$saved->driver_id, $saved->seats, $saved->got_off, $saved->paid_ils, $saved->paid_by, $saved->name, $saved->phone]);
        $this->assertSame('2027-01-02', $saved->travel_date->toDateString());
    }

    public function test_driver_sees_where_riders_of_todays_route_get_on_and_off_without_their_names(): void
    {
        $driver = $this->createDriverOnTheRoad();
        [$rider, $route] = [$this->createRider(), $driver->driverRoute];
        $trip = ['pickup_stop' => 'دير البلح', 'dropoff_stop' => 'ميناء غزة'];
        $this->createBooking($rider, $route, [...$trip, 'seats' => 2, 'status' => 'confirmed']);
        $this->createBooking($rider, $route, [...$trip, 'seats' => 1, 'status' => 'cancelled_by_rider']);
        $this->createBooking($rider, $route, [...$trip, 'seats' => 1, 'travel_date' => '2027-01-03']);
        $this->createBooking($rider, $this->createRoute($this->createDriver()), [...$trip, 'seats' => 4]);

        $response = $this->actingAs($driver)->getJson(self::URL);

        $response->assertOk()->assertJsonPath('rides', [
            ['from' => 'دير البلح', 'to' => 'ميناء غزة', 'seats' => 2, 'status' => 'confirmed'],
        ]);
    }

    public function test_seat_of_a_street_passenger_can_not_be_booked(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 4]);
        $this->send($driver, ['seats' => 3]);
        $rider = $this->createRider();
        $routeId = $driver->driverRoute->id;

        $tooMany = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $routeId, 'seats' => 2]);
        $tomorrow = $this->postJson('/api/bookings', ['route_id' => $routeId, 'seats' => 4, 'travel_date' => '2027-01-03']);
        $last = $this->postJson('/api/bookings', ['route_id' => $routeId, 'seats' => 1]);

        $tooMany->assertUnprocessable()->assertJsonPath('free_seats', 1);
        $tomorrow->assertCreated();
        $last->assertCreated();
    }

    public function test_driver_is_warned_about_reserved_seats_but_the_passenger_is_saved(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 4]);
        $this->createBooking($this->createRider(), $driver->driverRoute, ['seats' => 3]);

        $fits = $this->send($driver, ['key' => 'first', 'seats' => 1]);
        $full = $this->send($driver, ['key' => 'second', 'seats' => 2]);

        $fits->assertOk()->assertJsonPath('warning', null);
        $full->assertOk()
            ->assertJsonPath('free_seats', 0)
            ->assertJsonPath('warning', 'سجّلنا الراكب، لكن الركاب والحجوزات أكثر من مقاعد مركبتك. المقاعد: 4، ركاب بدون حجز: 3، محجوزة في التطبيق: 3.');
        $this->assertSame(2, StreetPassenger::count());
        $this->get('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 0);
    }

    public function test_warning_does_not_come_back_when_only_details_change(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 4]);
        $this->createBooking($this->createRider(), $driver->driverRoute, ['seats' => 4]);
        $this->send($driver, ['seats' => 1]);

        $response = $this->change($driver, ['revision' => 2, 'paid_ils' => 5]);

        $response->assertOk()->assertJsonPath('warning', null);
    }

    public function test_getting_off_frees_seats_one_by_one_and_keeps_the_amount(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($driver, ['seats' => 3, 'paid_ils' => 15]);

        $one = $this->change($driver, ['revision' => 2, 'got_off' => 1]);
        $all = $this->change($driver, ['revision' => 3, 'got_off' => 3]);

        $one->assertOk()->assertJsonPath('free_seats', 5);
        $all->assertOk()->assertJsonPath('free_seats', 7);
        $this->assertSame('15.00', StreetPassenger::sole()->paid_ils);
    }

    public function test_details_can_be_added_later_and_taken_away_again(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->send($driver);

        $this->change($driver, ['revision' => 2, 'paid_ils' => 12.5, 'paid_by' => 'bank', 'name' => 'أبو سامي', 'phone' => '0599123456'])->assertOk();
        $filled = $this->getJson(self::URL);
        $this->change($driver, ['revision' => 3, 'paid_ils' => null, 'phone' => null])->assertOk();
        $emptied = $this->getJson(self::URL);

        $filled->assertJsonPath('passengers', [[
            'key' => 'street-1', 'revision' => 2, 'seats' => 1, 'got_off' => 0,
            'paid_ils' => 12.5, 'paid_by' => 'bank', 'name' => 'أبو سامي', 'phone' => '0599123456',
        ]]);
        $emptied->assertJsonPath('passengers', [[
            'key' => 'street-1', 'revision' => 3, 'seats' => 1, 'got_off' => 0, 'paid_by' => 'bank', 'name' => 'أبو سامي',
        ]]);
    }

    public function test_nothing_paid_is_not_the_same_as_not_recorded(): void
    {
        $driver = $this->createDriverOnTheRoad();

        $this->send($driver, ['key' => 'free', 'paid_ils' => 0]);
        $this->send($driver, ['key' => 'unknown']);

        $this->assertSame('0.00', StreetPassenger::firstWhere('key', 'free')->paid_ils);
        $this->assertNull(StreetPassenger::firstWhere('key', 'unknown')->paid_ils);
    }

    public function test_same_entry_sent_twice_is_saved_once(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);

        $this->send($driver, ['seats' => 2]);
        $again = $this->send($driver, ['seats' => 2]);

        $again->assertOk()->assertJsonPath('free_seats', 5);
        $this->assertSame(1, StreetPassenger::count());
    }

    #[TestWith([1])]
    #[TestWith([2])]
    public function test_older_message_that_arrives_late_changes_nothing(int $revision): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->send($driver, ['revision' => 2, 'paid_ils' => 8]);

        $late = $this->send($driver, ['revision' => $revision, 'seats' => 3]);

        $late->assertOk()->assertJsonPath('passenger.revision', 2)->assertJsonPath('passenger.seats', 1);
        $this->assertSame('8.00', StreetPassenger::sole()->paid_ils);
    }

    public function test_removed_mistake_stays_away_and_keeps_no_name_or_number(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($driver, ['seats' => 2, 'paid_ils' => 9, 'name' => 'أبو سامي', 'phone' => '0599123456']);

        $removed = $this->change($driver, ['revision' => 5, 'is_removed' => true]);
        $late = $this->send($driver, ['revision' => 4, 'seats' => 2]);

        $late->assertOk()->assertJsonPath('passenger', null);
        $removed->assertOk()->assertJsonPath('passenger', null)->assertJsonPath('free_seats', 7);
        $this->getJson(self::URL)->assertJsonPath('passengers', []);
        $kept = StreetPassenger::withTrashed()->sole();
        $this->assertTrue($kept->trashed());
        $this->assertSame([null, null], [$kept->name, $kept->phone]);
    }

    public function test_ending_the_trip_frees_the_seats_and_keeps_the_amounts(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($driver, ['seats' => 3, 'paid_ils' => 15]);

        $this->postJson('/api/driver/position', ['is_trip_active' => false])->assertOk();

        $this->assertSame([3, 3, '15.00'], [StreetPassenger::sole()->seats, StreetPassenger::sole()->got_off, StreetPassenger::sole()->paid_ils]);
        $this->startTrip($driver);
        $this->get('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 7);
    }

    public function test_trip_that_ends_by_silence_frees_the_seats_of_its_own_passengers_only(): void
    {
        $silent = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($silent, ['key' => 'silent', 'seats' => 3]);
        $busy = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($busy, ['key' => 'busy', 'seats' => 2]);
        $silent->driverRoute->update(['last_position_at' => now()->subHours(2)->subMinute()]);

        $free = $this->get('/api/rides/active-vehicles')->json('vehicles.*.free_seats');
        $this->artisan('meshwar:forget-locations')->assertSuccessful();

        $this->assertSame([7, 5], $free);
        $this->assertSame(3, StreetPassenger::firstWhere('key', 'silent')->got_off);
        $this->assertSame(0, StreetPassenger::firstWhere('key', 'busy')->got_off);
    }

    public function test_suspended_driver_has_nobody_on_board_any_more(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);
        $this->send($driver, ['seats' => 3, 'paid_ils' => 15]);

        app(AccountSuspensionService::class)->suspend($driver, $this->createAdmin());

        $this->assertSame([3, '15.00'], [StreetPassenger::sole()->got_off, StreetPassenger::sole()->paid_ils]);
    }

    public function test_passenger_added_before_the_first_position_arrives_counts_once_it_does(): void
    {
        $driver = $this->createDriver(['seat_count' => 7]);
        $this->createRoute($driver);

        $early = $this->send($driver, ['seats' => 2]);
        $this->postJson('/api/driver/position', ['lat' => 31.44, 'lng' => 34.38, 'is_trip_active' => true])->assertOk();

        $early->assertOk()->assertJsonPath('free_seats', 7);
        $this->get('/api/rides/active-vehicles')->assertJsonPath('vehicles.0.free_seats', 5);
    }

    public function test_yesterdays_passenger_takes_no_seat_today_and_can_still_get_an_amount(): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);

        $response = $this->send($driver, ['day' => '2027-01-01', 'seats' => 3, 'paid_ils' => 20]);

        $response->assertOk()->assertJsonPath('free_seats', 7);
        $this->assertSame('2027-01-01', StreetPassenger::sole()->travel_date->toDateString());
        $this->getJson(self::URL)->assertJsonPath('passengers', []);
    }

    public function test_day_follows_gaza_after_midnight(): void
    {
        $this->travelTo('2027-01-02 22:30:00');
        $driver = $this->createDriverOnTheRoad();

        $response = $this->send($driver, ['day' => '2027-01-03']);

        $response->assertOk();
        $this->getJson(self::URL)->assertJsonPath('day', '2027-01-03')->assertJsonCount(1, 'passengers');
    }

    /**
     * @param  array<string, mixed>  $wrong
     */
    #[DataProvider('wrongEntries')]
    public function test_entry_that_can_not_be_true_is_refused(array $wrong, string $field): void
    {
        $driver = $this->createDriverOnTheRoad(['seat_count' => 7]);

        $response = $this->send($driver, $wrong);

        $response->assertUnprocessable()->assertOnlyJsonValidationErrors($field);
        $this->assertStringNotContainsString('(and', $response->json('message'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $response->json('message'));
        $this->assertSame(0, StreetPassenger::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function wrongEntries(): array
    {
        return [
            'more people than seats' => [['seats' => 8], 'seats'],
            'nobody' => [['seats' => 0], 'seats'],
            'tomorrow' => [['day' => '2027-01-03'], 'day'],
            'eight days ago' => [['day' => '2026-12-25'], 'day'],
            'negative amount' => [['paid_ils' => -1], 'paid_ils'],
            'amount in words' => [['paid_ils' => 'عشرة'], 'paid_ils'],
            'unknown way to pay' => [['paid_by' => 'gold'], 'paid_by'],
            'number with letters' => [['phone' => 'call me'], 'phone'],
            'very long name' => [['name' => str_repeat('س', 61)], 'name'],
            'no key' => [['key' => ''], 'key'],
        ];
    }

    public function test_change_to_an_entry_nobody_knows_is_refused(): void
    {
        $driver = $this->createDriverOnTheRoad();

        $response = $this->change($driver, ['revision' => 2, 'paid_ils' => 5]);

        $response->assertUnprocessable()->assertJsonPath('error', 'لم نجد هذا الراكب. أضفه من جديد.');
        $this->assertSame(0, StreetPassenger::withTrashed()->count());
    }

    public function test_only_drivers_with_a_vehicle_can_record_passengers(): void
    {
        $rider = $this->createRider();
        $withoutVehicle = User::factory()->create(['role' => 'driver', 'phone' => '0599000003']);

        $guest = $this->postJson(self::URL, $this->entry());
        $asRider = $this->send($rider);
        $riderReads = $this->getJson(self::URL);
        $noVehicle = $this->send($withoutVehicle);

        $guest->assertUnauthorized();
        $asRider->assertForbidden();
        $riderReads->assertForbidden();
        $noVehicle->assertUnprocessable()->assertJsonPath('error', 'سجّل مركبتك أولاً، لنعرف عدد مقاعدها.');
        $this->assertSame(0, StreetPassenger::count());
    }

    public function test_names_numbers_and_amounts_reach_nobody_but_their_driver(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->send($driver, ['paid_ils' => 77.25, 'paid_by' => 'bank', 'name' => 'أبو سامي', 'phone' => '0598765432']);
        $other = $this->createDriverOnTheRoad();
        $rider = $this->createRider();
        $this->createBooking($rider, $driver->driverRoute);

        $answers = [
            $this->actingAs($other)->getJson(self::URL),
            $this->getJson('/api/driver/manifest'),
            $this->getJson('/api/driver/history'),
            $this->actingAs($rider)->getJson('/api/rides/active-vehicles'),
            $this->getJson('/api/rides/map-pins'),
            $this->getJson('/api/rider/bookings'),
            $this->getJson('/api/routes/graph'),
            $this->actingAs($this->createAdmin())->get('/admin/accounts'),
            $this->get('/admin/log'),
        ];

        foreach ($answers as $answer) {
            $text = $answer->assertOk()->baseResponse->getContent();
            foreach (['أبو سامي', trim(json_encode('أبو سامي'), '"'), '0598765432', '77.25'] as $private) {
                $this->assertStringNotContainsString($private, $text);
            }
        }
    }

    public function test_driver_can_not_change_the_entry_of_another_driver(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->send($driver, ['paid_ils' => 5]);
        $other = $this->createDriverOnTheRoad();

        $response = $this->change($other, ['revision' => 9, 'is_removed' => true]);

        $response->assertUnprocessable();
        $this->assertSame('5.00', StreetPassenger::sole()->paid_ils);
    }

    public function test_day_shows_what_app_passengers_and_private_trips_paid(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $rider = $this->createRider();
        $route = $driver->driverRoute;
        $this->createBooking($rider, $route, ['status' => 'completed', 'seats' => 2, 'fare_ils' => 24]);
        $this->createBooking($rider, $route, ['status' => 'completed', 'seats' => 1, 'fare_ils' => null]);
        $this->createBooking($rider, $route, ['status' => 'boarded', 'fare_ils' => 12]);
        $this->createBooking($rider, $route, ['status' => 'completed', 'fare_ils' => 50, 'travel_date' => '2027-01-01']);
        $this->createBooking($rider, $route, ['status' => 'completed', 'fare_ils' => 60, 'travel_date' => null]);
        $private = $this->createSpecialRequest($rider);
        $this->createOffer($private, $driver, 'accepted');
        $private->update(['status' => 'completed']);
        $this->createOffer($this->createSpecialRequest($rider), $driver, 'accepted');
        $ofAnotherDriver = $this->createSpecialRequest($rider);
        $this->createOffer($ofAnotherDriver, $this->createDriver(), 'accepted');
        $ofAnotherDriver->update(['status' => 'completed']);

        $response = $this->actingAs($driver)->getJson(self::URL);

        $response->assertOk()
            ->assertJsonPath('app', ['passengers' => 3, 'ils' => 24, 'without_amount' => 1])
            ->assertJsonPath('private', ['trips' => 1, 'ils' => 40]);
    }

    public function test_income_of_all_time_includes_street_passengers(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->createBooking($this->createRider(), $driver->driverRoute, ['status' => 'completed', 'fare_ils' => 12]);
        $this->send($driver, ['key' => 'a', 'day' => '2027-01-01', 'paid_ils' => 7.5]);
        $this->send($driver, ['key' => 'b']);
        $this->send($driver, ['key' => 'c', 'paid_ils' => 100]);
        $this->change($driver, ['key' => 'c', 'revision' => 2, 'is_removed' => true]);

        $all = $this->getJson('/api/driver/history');
        $page = $this->getJson('/api/driver/history?page=1');

        foreach ([$all, $page] as $response) {
            $response->assertJsonPath('stats.total_earned_ils', 19.5)->assertJsonPath('stats.street_ils', 7.5);
        }
    }

    public function test_names_and_numbers_are_deleted_after_thirty_days_and_amounts_stay(): void
    {
        $driver = $this->createDriver();
        $person = ['driver_id' => $driver->id, 'seats' => 1, 'got_off' => 1, 'revision' => 1, 'paid_ils' => 6, 'paid_by' => 'bank', 'name' => 'أبو سامي', 'phone' => '0599123456'];
        $old = StreetPassenger::create([...$person, 'key' => 'old', 'travel_date' => GazaTime::today()->subDays(30)]);
        $new = StreetPassenger::create([...$person, 'key' => 'new', 'travel_date' => GazaTime::today()->subDays(29)]);

        $this->artisan('schedule:test', ['--name' => 'meshwar:forget-passengers'])->assertSuccessful();
        $this->artisan('meshwar:forget-passengers')->assertSuccessful();

        $this->assertSame([null, null, '6.00'], [$old->fresh()->name, $old->fresh()->phone, $old->fresh()->paid_ils]);
        $this->assertSame(['أبو سامي', '0599123456'], [$new->fresh()->name, $new->fresh()->phone]);
    }

    public function test_route_can_not_be_deleted_with_a_street_passenger_on_board(): void
    {
        $driver = $this->createDriverOnTheRoad();
        $this->createRoute($driver, ['name' => 'خط آخر', 'is_active' => false]);
        $route = $driver->driverRoute;
        $this->send($driver);

        $during = $this->deleteJson("/api/driver/routes/{$route->id}", ['confirmed' => true]);
        $this->change($driver, ['revision' => 2, 'got_off' => 1]);
        $after = $this->deleteJson("/api/driver/routes/{$route->id}", ['confirmed' => true]);

        $during->assertUnprocessable()->assertJsonPath('error', 'معك راكب على هذا الخط الآن. أنهِ رحلته أولاً ثم احذف الخط.');
        $after->assertOk();
        $this->assertSame(1, StreetPassenger::count());
    }

    public function test_booking_history_is_untouched_by_street_passengers(): void
    {
        $driver = $this->createDriverOnTheRoad();

        $this->send($driver, ['seats' => 2, 'paid_ils' => 10]);

        $this->assertSame(0, Booking::count());
        $this->getJson('/api/driver/history')->assertJsonPath('trips', [])->assertJsonPath('stats.total_completed_trips', 0);
    }

    public function test_driver_home_has_the_button_beside_the_trip_and_says_how_long_names_stay(): void
    {
        $driver = $this->createDriverOnTheRoad();

        $page = $this->actingAs($driver)->get('/driver');

        $page->assertOk()->assertSee('راكب بدون حجز')->assertSee('نحذف الاسم والرقم تلقائياً بعد 30 يوماً');
    }

    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function test_driver_home_leaves_the_card_out_without_a_vehicle_or_route(bool $hasRoute, bool $hasVehicle): void
    {
        $driver = $this->createDriver();
        if ($hasRoute) {
            $this->createRoute($driver);
        }
        if (! $hasVehicle) {
            $driver->vehicle->delete();
        }

        $page = $this->actingAs($driver->fresh())->get('/driver');

        $page->assertOk()->assertDontSee('راكب بدون حجز');
    }

    /**
     * @param  array<string, mixed>  $vehicle
     */
    private function createDriverOnTheRoad(array $vehicle = []): User
    {
        $driver = $this->createDriver($vehicle);
        $this->createRoute($driver);
        $this->startTrip($driver);

        return $driver;
    }

    private function startTrip(User $driver): void
    {
        DriverRoute::query()->where('driver_id', $driver->id)->update([
            'is_trip_active' => true, 'last_latitude' => 31.44, 'last_longitude' => 34.38, 'last_landmark' => 'دير البلح', 'last_position_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function entry(array $details = []): array
    {
        return ['key' => 'street-1', 'revision' => 1, 'day' => '2027-01-02', 'seats' => 1, ...$details];
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function send(User $driver, array $details = []): TestResponse
    {
        return $this->actingAs($driver)->postJson(self::URL, $this->entry($details));
    }

    /**
     * Only what changed, as the phone sends it.
     *
     * @param  array<string, mixed>  $changes
     */
    private function change(User $driver, array $changes): TestResponse
    {
        return $this->actingAs($driver)->postJson(self::URL, ['key' => 'street-1', 'day' => '2027-01-02', ...$changes]);
    }
}
