<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Notifications\MishwarNotification;
use App\Notifications\SendPhoneAlert;
use App\Services\AccountSuspensionService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use NotificationChannels\WebPush\PushSubscription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\CreatesTransitData;
use Tests\HasPhones;
use Tests\TestCase;

/**
 * Alerts that reach a phone while the app is closed. The push services are never really asked.
 */
class ClosedAppAlertTest extends TestCase
{
    use CreatesTransitData;
    use HasPhones;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setTheAlertKeys();
    }

    public function test_new_booking_reaches_the_drivers_closed_phone_in_the_background(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(status: 201)]);
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);
        $this->givePhone($driver);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertCreated();
        Http::assertNothingSent();
        $this->runTheQueue();
        Http::assertSentCount(1);
        // Until the day ends in Gaza: from 09:00 to 22:00 in the server's time, which is two hours behind
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/fcm/send/phone-1'
            && $request->header('Urgency') === ['high']
            && abs((int) $request->header('TTL')[0] - 13 * 3600) <= 1);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    /**
     * @param  Closure(self, Booking): void  $cancel
     */
    #[DataProvider('cancellations')]
    public function test_cancelled_booking_reaches_the_other_person_on_every_phone(Closure $cancel, string $whoIsTold): void
    {
        Queue::fake();
        [$driver, $rider] = [$this->createDriver(), $this->createRider()];
        $booking = $this->createBooking($rider, $this->createRoute($driver));
        foreach (['driver' => $driver, 'rider' => $rider] as $name => $person) {
            $this->givePhone($person, "https://fcm.googleapis.com/fcm/send/{$name}-1");
            $this->givePhone($person, "https://fcm.googleapis.com/fcm/send/{$name}-2");
        }

        $cancel($this, $booking);

        $this->assertNotSame('confirmed', $booking->fresh()->status);
        $told = Queue::pushed(SendPhoneAlert::class)->map(fn (SendPhoneAlert $alert): string => basename($alert->phone->endpoint));
        $this->assertSame(["{$whoIsTold}-1", "{$whoIsTold}-2"], $told->all());
    }

    /**
     * @return array<string, array{Closure(self, Booking): void, string}>
     */
    public static function cancellations(): array
    {
        return [
            'by the rider' => [fn (self $test, Booking $booking) => $test->actingAs($booking->rider)->postJson("/api/bookings/{$booking->id}/cancel")->assertOk(), 'driver'],
            'by the driver' => [fn (self $test, Booking $booking) => $test->actingAs($booking->route->driver)->postJson("/api/driver/bookings/{$booking->id}/cancel")->assertOk(), 'rider'],
            'by a day off' => [fn (self $test, Booking $booking) => $test->actingAs($booking->route->driver)->postJson('/api/driver/schedules', ['confirmed' => true, 'schedules' => [['day_of_week' => 6, 'is_day_off' => true]]])->assertOk(), 'rider'],
            'by suspending the driver' => [fn (self $test, Booking $booking) => $test->app->make(AccountSuspensionService::class)->suspend($booking->route->driver, $test->createAdmin()), 'rider'],
            'by suspending the rider' => [fn (self $test, Booking $booking) => $test->app->make(AccountSuspensionService::class)->suspend($booking->rider, $test->createAdmin()), 'driver'],
        ];
    }

    public function test_news_that_needs_no_action_stays_inside_the_app(): void
    {
        Queue::fake();
        [$driver, $rider] = [$this->createDriver(), $this->createRider()];
        $booking = $this->createBooking($rider, $this->createRoute($driver), ['status' => 'boarded']);
        $this->givePhone($rider);

        $response = $this->actingAs($driver)->postJson("/api/bookings/{$booking->id}/complete");

        $response->assertOk();
        $this->assertSame(1, $rider->notifications()->count());
        Queue::assertNothingPushed();
    }

    public function test_booking_that_is_not_saved_sends_nothing(): void
    {
        $driver = $this->createDriver();
        $this->givePhone($driver);

        try {
            DB::transaction(function () use ($driver): void {
                $driver->notify($this->alert());
                throw new RuntimeException('Something failed after it');
            });
        } catch (RuntimeException) {
            // The point is what is left behind
        }

        $this->assertSame([0, 0], [$driver->notifications()->count(), DB::table('jobs')->count()]);
    }

    public function test_without_the_keys_nothing_is_sent_and_the_list_in_the_app_still_works(): void
    {
        config(['webpush.vapid.private_key' => null]);
        $driver = $this->createDriver();
        $this->givePhone($driver);

        $driver->notify($this->alert());

        $this->assertSame([1, 0], [$driver->notifications()->count(), DB::table('jobs')->count()]);
    }

    public function test_phone_shows_the_same_text_as_the_list_and_opens_its_page(): void
    {
        $driver = $this->createDriver();
        $driver->notify($this->alert());
        $saved = $driver->notifications()->sole();
        $alert = $this->alert();
        $alert->id = $saved->id;

        $shown = $alert->toWebPush()->toArray();

        $this->assertSame(['حجز مقعد جديد', 'حجز سمر على رحلتك', $saved->id, 'rtl', 'ar', ['url' => '/driver/manifest?date=2027-01-02']],
            [$shown['title'], $shown['body'], $shown['tag'], $shown['dir'], $shown['lang'], $shown['data']]);
        $this->assertTrue($saved->data['reaches_phone']);
    }

    public function test_very_long_text_still_fits_into_an_alert(): void
    {
        Http::fake(['*' => Http::response(status: 201)]);
        $driver = $this->createDriver();
        $this->givePhone($driver);

        $driver->notify($this->alert(message: str_repeat('سبب ', 1000)));
        $this->runTheQueue();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => strlen($request->body()) <= 4096);
    }

    #[TestWith([404])]
    #[TestWith([410])]
    public function test_address_that_no_longer_exists_is_forgotten(int $status): void
    {
        Http::fake(['*/phone-1' => Http::response(status: $status), '*/tablet' => Http::response(status: 201)]);
        $driver = $this->createDriver();
        $this->givePhone($driver);
        $this->givePhone($driver, 'https://fcm.googleapis.com/fcm/send/tablet');

        $driver->notify($this->alert());
        $this->runTheQueue();

        $this->assertSame(['https://fcm.googleapis.com/fcm/send/tablet'], $driver->pushSubscriptions()->pluck('endpoint')->all());
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_only_the_phone_that_failed_is_tried_again_later(bool $isUnreachable): void
    {
        $isDown = true;
        Http::fake([
            '*/phone-1' => function () use (&$isDown, $isUnreachable) {
                if ($isDown && $isUnreachable) {
                    throw new ConnectionException('No connection');
                }

                return Http::response(status: $isDown ? 503 : 201);
            },
            '*/tablet' => Http::response(status: 201),
        ]);
        $driver = $this->createDriver();
        $this->givePhone($driver);
        $this->givePhone($driver, 'https://fcm.googleapis.com/fcm/send/tablet');
        $driver->notify($this->alert());

        $this->runTheQueue();

        $this->assertSame([1, 2], [DB::table('jobs')->count(), $driver->pushSubscriptions()->count()]);
        $isDown = false;
        $this->travel(2)->minutes();
        $this->runTheQueue();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/tablet')));
    }

    public function test_alert_of_a_past_trip_is_dropped(): void
    {
        Http::fake();
        $driver = $this->createDriver();
        $this->givePhone($driver);
        $driver->notify($this->alert());
        $this->travelTo('2027-01-02 22:00:01');

        $this->runTheQueue();

        Http::assertNothingSent();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_phone_that_signed_out_in_the_meantime_gets_nothing(): void
    {
        Http::fake();
        $driver = $this->createDriver();
        $this->givePhone($driver);
        $driver->notify($this->alert());
        PushSubscription::query()->delete();

        $this->runTheQueue();

        Http::assertNothingSent();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_scheduled_tasks_send_the_alerts_and_forget_failed_ones(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('queue:work database --stop-when-empty --sleep=0')
            ->expectsOutputToContain('queue:prune-failed --hours=24')
            ->assertSuccessful();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_page_gets_the_public_key_and_never_the_private_one(bool $areKeysSet): void
    {
        $public = config('webpush.vapid.public_key');
        $private = config('webpush.vapid.private_key');
        config(['webpush.vapid.private_key' => $areKeysSet ? $private : null]);

        $response = $this->actingAs($this->createRider())->get('/');

        $response->assertOk()->assertDontSee($private);
        $areKeysSet ? $response->assertSee($public) : $response->assertDontSee($public);
    }

    public function test_list_says_which_news_also_reach_a_closed_phone(): void
    {
        $driver = $this->createDriver();
        $driver->notify(new MishwarNotification('تقييم جديد', 'قيّمك راكب', 'rating'));
        $this->travel(1)->minutes();
        $driver->notify($this->alert());

        $response = $this->actingAs($driver)->getJson('/api/notifications');

        $response->assertOk()
            ->assertJsonPath('notifications.0.reaches_phone', true)
            ->assertJsonPath('notifications.1.reaches_phone', false);
    }

    private function alert(string $message = 'حجز سمر على رحلتك'): MishwarNotification
    {
        return new MishwarNotification(
            title: 'حجز مقعد جديد',
            message: $message,
            type: 'booking',
            icon: 'van',
            actionUrl: route('driver.manifest', ['date' => '2027-01-02']),
            phoneUntil: now()->setTime(22, 0),
        );
    }

    /**
     * What the scheduled task does every minute.
     */
    private function runTheQueue(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
    }
}
