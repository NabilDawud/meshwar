<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChatMessage;
use App\Models\DriverRoute;
use App\Models\LocationShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class AdminAccountsTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string SUSPENDED = 'أوقفنا هذا الحساب على مشوار، ولا يمكن استخدامه الآن.';

    #[TestWith(['سعاد'])]
    #[TestWith(['0599777'])]
    #[TestWith(['souad@'])]
    public function test_admin_finds_an_account_by_name_phone_or_email(string $search): void
    {
        $this->createRider(['name' => 'سعاد النجار', 'phone' => '0599777111', 'email' => 'souad@example.com']);
        $this->createRider(['name' => 'خالد عمر', 'phone' => '0599222333', 'email' => 'khaled@example.com']);
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin/accounts?'.http_build_query(['q' => $search]));

        $response->assertOk()->assertSee('سعاد النجار')->assertDontSee('خالد عمر');
    }

    public function test_search_signs_are_read_as_plain_text(): void
    {
        $this->createRider(['name' => 'سعاد النجار']);
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin/accounts?q=%25');

        $response->assertOk()->assertDontSee('سعاد النجار');
    }

    public function test_account_name_is_shown_as_text_and_never_run(): void
    {
        $account = $this->createRider(['name' => '<script>alert(1)</script>']);
        $this->actingAs($this->createAdmin());
        $this->changeAccount($account, 'suspend');

        foreach (['/admin/accounts', "/admin/accounts/{$account->id}/restore", '/admin/log'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('<script>alert(1)</script>', escape: false)->assertSee('<script>alert(1)</script>');
        }
    }

    public function test_admin_never_sees_a_private_chat_or_a_live_location(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver, ['is_trip_active' => true, 'last_latitude' => 31.4567, 'last_longitude' => 34.3987, 'last_landmark' => 'قرب المخبز', 'last_position_at' => now()]);
        $rider = $this->createRider();
        $this->createShare($this->createBooking($rider, $route));
        $offer = $this->createOffer($this->createSpecialRequest($rider), $driver);
        ChatMessage::create(['offer_id' => $offer->id, 'sender_id' => $rider->id, 'message' => 'رسالة خاصة جداً']);
        $this->actingAs($this->createAdmin());

        foreach (['/admin', '/admin/accounts', "/admin/accounts/{$driver->id}/suspend", "/admin/accounts/{$rider->id}/suspend", '/admin/log'] as $page) {
            $response = $this->get($page);

            $response->assertOk();
            foreach (['رسالة خاصة جداً', '31.45', '34.39', '31.61', '34.51', 'قرب المخبز'] as $private) {
                $response->assertDontSee($private);
            }
        }
    }

    public function test_question_before_suspending_a_driver_says_how_many_people_it_affects(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $rider = $this->createRider();
        $this->createBooking($rider, $route);
        $this->createBooking($rider, $route, ['travel_date' => today()->addDay()]);
        $this->createOffer($this->createSpecialRequest($this->createRider()), $driver, 'accepted');
        $this->createBooking($this->createRider(), $route, ['status' => 'completed']);
        $this->actingAs($this->createAdmin());

        $response = $this->get("/admin/accounts/{$driver->id}/suspend");

        $response->assertOk()
            ->assertSee($driver->name)
            ->assertViewHas('tripsAffected', 3)
            ->assertViewHas('peopleAffected', 2);
        $this->assertNull($driver->refresh()->suspended_at);
    }

    public function test_suspended_drivers_car_disappears_for_riders_everywhere(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        [$otherDriver, $otherRoute] = $this->driverOnTheRoad();
        $before = $this->whatRidersSee();

        $this->suspend($driver);

        $both = [$driver->id, $otherDriver->id];
        $this->assertSame(['pins' => 2, 'cars' => $both, 'tomorrow' => $both, 'routes' => [$route->id, $otherRoute->id], 'planned' => [$route->id, $otherRoute->id]], $before);
        $this->assertSame(['pins' => 1, 'cars' => [$otherDriver->id], 'tomorrow' => [$otherDriver->id], 'routes' => [$otherRoute->id], 'planned' => [$otherRoute->id]], $this->whatRidersSee());
    }

    public function test_suspended_driver_cannot_be_booked(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $this->suspend($driver);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'seats' => 1]);

        $response->assertUnprocessable()->assertJsonPath('error', 'هذا السائق لم يعد متاحاً على مشوار. اختر سيارة أخرى.');
        $this->assertDatabaseEmpty('bookings');
    }

    public function test_suspending_a_driver_cancels_upcoming_bookings_and_tells_each_rider(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $rider = $this->createRider();
        $today = $this->createBooking($rider, $route);
        $undated = $this->createBooking($rider, $route, ['travel_date' => null]);
        $later = $this->createBooking($rider, $route, ['travel_date' => today()->addDays(3)]);
        $onBoard = $this->createBooking($rider, $route, ['status' => 'boarded']);
        $past = $this->createBooking($rider, $route, ['travel_date' => today()->subDay()]);
        $someoneElses = $this->createBooking($rider, $this->driverOnTheRoad()[1]);

        $this->suspend($driver);

        foreach ([$today, $undated, $later] as $booking) {
            $this->assertSame('cancelled_by_driver', $booking->refresh()->status);
            $this->assertSame('السائق لم يعد متاحاً على مشوار. احجز مع سائق آخر.', $booking->cancellation_reason);
            $this->assertSame('ملغي', $booking->status_arabic);
        }
        $this->assertSame('boarded', $onBoard->refresh()->status);
        $this->assertSame('confirmed', $past->refresh()->status);
        $this->assertSame('confirmed', $someoneElses->refresh()->status);
        $this->assertSame(3, $rider->notifications()->count());
        $this->assertStringContainsString('السائق لم يعد متاحاً على مشوار', $rider->notifications()->first()->data['message']);
    }

    public function test_suspending_a_driver_forgets_live_locations(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $share = $this->createShare($this->createBooking($this->createRider(), $route, ['status' => 'boarded']));

        $this->suspend($driver);

        $this->assertDatabaseHas('location_shares', ['id' => $share->id, 'status' => 'ended', 'last_latitude' => null, 'last_longitude' => null]);
        $this->assertDatabaseHas('driver_routes', ['id' => $route->id, 'is_trip_active' => false, 'last_latitude' => null, 'last_longitude' => null]);
    }

    public function test_suspending_a_driver_ends_private_trips_and_open_offers(): void
    {
        [$driver] = $this->driverOnTheRoad();
        $rider = $this->createRider();
        $agreed = $this->createSpecialRequest($rider);
        $agreedOffer = $this->createOffer($agreed, $driver, 'accepted');
        $open = $this->createSpecialRequest($rider);
        $openOffer = $this->createOffer($open, $driver);
        $done = $this->createSpecialRequest($rider, ['departure_date' => today()->subWeek()]);
        $this->createOffer($done, $driver, 'accepted');

        $this->suspend($driver);

        $this->assertSame('cancelled', $agreed->refresh()->status);
        $this->assertSame('rejected', $agreedOffer->refresh()->status);
        $this->assertSame('open', $open->refresh()->status);
        $this->assertSame('rejected', $openOffer->refresh()->status);
        $this->assertSame('accepted', $done->refresh()->status);
        $this->assertSame(1, $rider->notifications()->count());
    }

    public function test_rider_cannot_accept_an_offer_that_was_withdrawn(): void
    {
        [$driver] = $this->driverOnTheRoad();
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider);
        $offer = $this->createOffer($request, $driver);
        $this->suspend($driver);

        $response = $this->actingAs($rider)->postJson("/api/requests/{$request->id}/offers/{$offer->id}/accept", ['price_ils' => 40]);

        $response->assertUnprocessable()->assertJsonPath('error', 'هذا العرض لم يعد متاحاً. اختر عرضاً آخر.');
        $this->assertSame('open', $request->refresh()->status);
    }

    public function test_suspending_a_rider_frees_their_seats_and_tells_each_driver(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $rider = $this->createRider(['name' => 'راكب موقوف']);
        $booking = $this->createBooking($rider, $route, ['seats' => 3]);
        $agreed = $this->createSpecialRequest($rider);
        $this->createOffer($agreed, $driver, 'accepted');
        $open = $this->createSpecialRequest($rider);

        $this->suspend($rider);

        $this->assertSame('cancelled_by_rider', $booking->refresh()->status);
        $this->assertSame('cancelled', $agreed->refresh()->status);
        $this->assertSame('cancelled', $open->refresh()->status);
        $this->assertSame(7, $this->getJson('/api/rides/active-vehicles')->json('vehicles.0.free_seats'));
        $this->assertSame(2, $driver->notifications()->count());
        $this->assertStringContainsString('راكب موقوف', $driver->notifications()->first()->data['message']);
    }

    public function test_suspended_person_is_signed_out_on_the_next_page(): void
    {
        $rider = $this->createRider(['remember_token' => 'on-the-phone']);
        $this->suspend($rider);
        $this->actingAs($rider);

        $response = $this->followingRedirects()->get('/bookings');

        $response->assertOk()->assertSee(self::SUSPENDED);
        $this->assertGuest();
        $this->assertNotSame('on-the-phone', $rider->refresh()->remember_token);
        $this->get('/')->assertOk();
    }

    public function test_suspended_persons_phone_gets_a_403_and_changes_nothing(): void
    {
        [, $route] = $this->driverOnTheRoad();
        $rider = $this->createRider();
        $this->suspend($rider);

        $response = $this->actingAs($rider)->postJson('/api/bookings', ['route_id' => $route->id, 'seats' => 1]);

        $response->assertForbidden()->assertJsonPath('error', self::SUSPENDED);
        $this->assertDatabaseEmpty('bookings');
    }

    public function test_suspended_person_cannot_sign_in_with_google(): void
    {
        $rider = $this->createRider(['google_id' => 'google-1']);
        $this->suspend($rider);
        $this->post('/logout');
        Socialite::fake('google', GoogleUser::fake(['id' => 'google-1', 'email' => $rider->email, 'email_verified' => true]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'))->assertSessionHasErrors(['auth' => self::SUSPENDED]);
        $this->assertGuest();
    }

    public function test_restored_driver_is_back_but_cancelled_bookings_stay_cancelled(): void
    {
        [$driver, $route] = $this->driverOnTheRoad();
        $booking = $this->createBooking($this->createRider(), $route);
        $this->suspend($driver);

        $response = $this->changeAccount($driver, 'restore');

        $response->assertRedirect(route('admin.accounts'));
        $this->assertNull($driver->refresh()->suspended_at);
        $this->assertSame([$driver->id], $this->getJson('/api/rides/active-vehicles')->json('vehicles.*.driver_id'));
        $this->assertSame('cancelled_by_driver', $booking->refresh()->status);
        $this->actingAs($driver)->get('/driver')->assertOk();
    }

    public function test_suspending_and_restoring_are_logged(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        [$driver, $route] = $this->driverOnTheRoad();
        $this->createBooking($this->createRider(), $route);

        $this->suspend($driver);
        $this->travelTo('2027-01-10 10:00:00');
        $this->changeAccount($driver, 'restore');

        $subject = "{$driver->name} (#{$driver->id})";
        $this->assertDatabaseCount('admin_actions', 2);
        $this->assertDatabaseHas('admin_actions', ['action' => 'account_suspended', 'subject' => $subject, 'before' => 'فعّال', 'after' => 'موقوف، رحلات أُلغيت: 1', 'created_at' => '2027-01-10 09:00:00']);
        $this->assertDatabaseHas('admin_actions', ['action' => 'account_restored', 'subject' => $subject, 'before' => 'موقوف', 'after' => 'فعّال', 'created_at' => '2027-01-10 10:00:00']);
    }

    public function test_sending_the_same_suspension_twice_changes_and_logs_it_once(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $rider = $this->createRider();
        $this->suspend($rider);
        $this->travelTo('2027-01-10 09:05:00');

        $response = $this->changeAccount($rider, 'suspend');

        $response->assertRedirect(route('admin.accounts'));
        $this->assertSame('2027-01-10 09:00:00', $rider->refresh()->suspended_at->toDateTimeString());
        $this->assertDatabaseCount('admin_actions', 1);
    }

    public function test_admin_account_cannot_be_suspended(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $question = $this->get("/admin/accounts/{$admin->id}/suspend");
        $change = $this->post("/admin/accounts/{$admin->id}/suspend");

        $question->assertNotFound();
        $change->assertNotFound();
        $this->assertNull($admin->refresh()->suspended_at);
    }

    public function test_account_that_does_not_exist_is_a_404(): void
    {
        $this->actingAs($this->createAdmin());

        $this->get('/admin/accounts/999/suspend')->assertNotFound();
        $this->post('/admin/accounts/999/suspend')->assertNotFound();
    }

    private function suspend(User $account): void
    {
        $this->changeAccount($account, 'suspend')->assertRedirect(route('admin.accounts'));

        $this->assertNotNull($account->refresh()->suspended_at);
    }

    private function changeAccount(User $account, string $change): TestResponse
    {
        return $this->actingAs(User::firstWhere('is_admin', true) ?? $this->createAdmin())->post("/admin/accounts/{$account->id}/{$change}");
    }

    /**
     * @return array{User, DriverRoute}
     */
    private function driverOnTheRoad(): array
    {
        $driver = $this->createDriver();

        return [$driver, $this->createRoute($driver, [
            'is_trip_active' => true,
            'last_latitude' => 31.4567,
            'last_longitude' => 34.3987,
            'last_position_at' => Carbon::now(),
        ])];
    }

    private function createShare(Booking $booking): LocationShare
    {
        return LocationShare::create([
            'booking_id' => $booking->id,
            'rider_id' => $booking->rider_id,
            'driver_id' => $booking->route->driver_id,
            'status' => 'active',
            'last_latitude' => 31.6123,
            'last_longitude' => 34.5123,
            'last_shared_at' => now(),
            'expires_at' => now()->addMinutes(15),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function whatRidersSee(): array
    {
        return [
            'pins' => $this->getJson('/api/rides/map-pins')->json('count'),
            'cars' => $this->getJson('/api/rides/active-vehicles')->json('vehicles.*.driver_id'),
            'tomorrow' => $this->getJson('/api/rides/active-vehicles?date='.today()->addDay()->toDateString())->json('vehicles.*.driver_id'),
            'routes' => $this->getJson('/api/routes/graph')->json('routes.*.id'),
            'planned' => collect($this->getJson('/api/rides/plan?'.http_build_query(['from' => 'دير البلح', 'to' => 'ميناء غزة']))->json('itineraries'))
                ->where('type', 'direct')->pluck('route_id')->all(),
        ];
    }
}
