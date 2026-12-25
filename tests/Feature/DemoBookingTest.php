<?php

namespace Tests\Feature;

use App\Models\DemoBooking;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesTransitData;
use Tests\TestCase;

class DemoBookingTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string BEACH = 'بحر دير البلح - شارع الرشيد';

    private const string PORT = 'ميناء غزة - شارع الرشيد';

    public function test_demo_booking_is_saved_apart_from_real_bookings_and_reaches_nobody(): void
    {
        Notification::fake();
        $this->turnDemoOn();
        $this->createRoute($this->createDriver(), ['status' => 'off_route']);
        $rider = $this->createRider();

        $response = $this->actingAs($rider)->book(['seats' => 2]);

        $response->assertCreated()->assertJsonPath('ok', true);
        $this->assertDatabaseCount('demo_bookings', 1);
        $this->assertDatabaseHas('demo_bookings', [
            'rider_id' => $rider->id, 'pickup_stop' => self::BEACH, 'dropoff_stop' => self::PORT, 'seats' => 2, 'fare_ils' => 16,
        ]);
        $this->assertDatabaseEmpty('bookings');
        Notification::assertNothingSent();
    }

    public function test_rider_sees_the_demo_booking_labelled_and_apart_from_real_ones(): void
    {
        $this->turnDemoOn();
        $this->actingAs($this->createRider())->book();

        $page = $this->get('/bookings');
        $list = $this->getJson('/api/rider/bookings');

        $page->assertOk()->assertSeeInOrder(['لن تأتي أي سيارة', 'تجريبي', self::BEACH, self::PORT]);
        $list->assertOk()->assertJsonPath('count', 0);
    }

    public function test_rider_does_not_see_the_demo_bookings_of_others(): void
    {
        $this->turnDemoOn();
        $this->actingAs($this->createRider())->book();

        $response = $this->actingAs($this->createRider())->get('/bookings');

        $response->assertOk()->assertDontSee(self::BEACH);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('bookingsThatCannotWork')]
    public function test_booking_that_cannot_work_is_refused(array $changes): void
    {
        $this->turnDemoOn();

        $response = $this->actingAs($this->createRider())->book($changes);

        $response->assertUnprocessable();
        $this->assertDatabaseEmpty('demo_bookings');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function bookingsThatCannotWork(): array
    {
        return [
            'unknown car' => [['car' => 6]],
            'the other way' => [['pickup_stop' => self::PORT, 'dropoff_stop' => self::BEACH]],
            'stop on another line' => [['dropoff_stop' => 'مفترق السرايا - وسط غزة']],
            'no stop' => [['pickup_stop' => '']],
            'no seats' => [['seats' => 0]],
            'more seats than the car has' => [['seats' => 11]],
            'yesterday' => [['travel_date' => '2020-01-01']],
            'not a day' => [['travel_date' => 'tomorrow']],
        ];
    }

    public function test_nobody_can_book_while_the_demo_is_off(): void
    {
        $response = $this->actingAs($this->createRider())->book();

        $response->assertUnprocessable()->assertJsonPath('error', 'لم تعد هذه السيارة التجريبية متاحة. حدّث الصفحة.');
        $this->assertDatabaseEmpty('demo_bookings');
    }

    public function test_driver_cannot_make_a_demo_booking(): void
    {
        $this->turnDemoOn();

        $response = $this->actingAs($this->createDriver())->book();

        $response->assertForbidden();
        $this->assertDatabaseEmpty('demo_bookings');
    }

    public function test_guest_cannot_make_a_demo_booking(): void
    {
        $this->turnDemoOn();

        $response = $this->book();

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('demo_bookings');
    }

    public function test_sixth_demo_booking_on_one_day_is_refused(): void
    {
        $this->turnDemoOn();
        $this->actingAs($this->createRider());
        foreach (range(1, 5) as $ignored) {
            $this->book()->assertCreated();
        }

        $response = $this->book();

        $response->assertUnprocessable();
        $this->assertDatabaseCount('demo_bookings', 5);
    }

    /**
     * Midnight in Gaza is 22:00 on the server in winter.
     */
    public function test_demo_booking_is_gone_after_midnight_in_gaza(): void
    {
        $this->travelTo('2027-01-10 21:00:00');
        $this->turnDemoOn();
        $this->actingAs($this->createRider())->book(['travel_date' => '2027-01-12']);

        $this->travelTo('2027-01-10 21:59:00');
        $this->get('/bookings')->assertSee(self::BEACH);
        $this->artisan('model:prune', ['--model' => [DemoBooking::class]])->assertSuccessful();
        $this->assertDatabaseCount('demo_bookings', 1);

        $this->travelTo('2027-01-10 22:01:00');
        $this->get('/bookings')->assertDontSee(self::BEACH);
        $this->artisan('model:prune', ['--model' => [DemoBooking::class]])->assertSuccessful();
        $this->assertDatabaseEmpty('demo_bookings');
    }

    public function test_server_deletes_old_demo_bookings_by_itself_every_hour(): void
    {
        $jobs = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $job): bool => str_contains((string) $job->command, 'model:prune') && str_contains($job->command, 'DemoBooking'));

        $this->assertCount(1, $jobs);
        $this->assertSame('0 * * * *', $jobs->first()->expression);
    }

    public function test_deleting_an_account_deletes_its_demo_bookings(): void
    {
        $this->turnDemoOn();
        $rider = $this->createRider();
        $this->actingAs($rider)->book();

        User::query()->whereKey($rider->id)->delete();

        $this->assertDatabaseEmpty('demo_bookings');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function book(array $changes = []): TestResponse
    {
        return $this->postJson('/api/demo-bookings', [
            'car' => 1,
            'travel_date' => today()->toDateString(),
            'seats' => 1,
            'pickup_stop' => self::BEACH,
            'dropoff_stop' => self::PORT,
            ...$changes,
        ]);
    }
}
