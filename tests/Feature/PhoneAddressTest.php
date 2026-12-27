<?php

namespace Tests\Feature;

use App\Services\AccountSuspensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use NotificationChannels\WebPush\PushSubscription;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\HasPhones;
use Tests\TestCase;

/**
 * Where a phone can be reached while the app is closed, and when we forget it. Phones are shared.
 */
class PhoneAddressTest extends TestCase
{
    use CreatesTransitData;
    use HasPhones;
    use RefreshDatabase;

    #[TestWith(['https://fcm.googleapis.com/fcm/send/abc:DEF-1_2'])]
    #[TestWith(['https://updates.push.services.mozilla.com/wpush/v2/gAAAA_-='])]
    #[TestWith(['https://web.push.apple.com/QABC-_'])]
    #[TestWith(['https://wns2-db5p.notify.windows.com/w/?token=BQY%2bx'])]
    public function test_turning_alerts_on_saves_the_address_of_the_phone(string $endpoint): void
    {
        $rider = $this->createRider();
        $address = $this->phoneAddress($endpoint);

        $response = $this->actingAs($rider)->postJson('/api/notifications/phone', [...$address, 'expirationTime' => null]);

        $response->assertOk()->assertJsonPath('ok', true);
        $phone = $rider->pushSubscriptions()->sole();
        $this->assertSame([$endpoint, $address['keys']['p256dh'], $address['keys']['auth']], [$phone->endpoint, $phone->public_key, $phone->auth_token]);
    }

    #[TestWith(['http://fcm.googleapis.com/fcm/send/1'])]
    #[TestWith(['https://example.com/fcm/send/1'])]
    #[TestWith(['https://127.0.0.1/'])]
    #[TestWith(['https://fcm.googleapis.com.example.com/1'])]
    #[TestWith(['https://fcm.googleapis.com@example.com/1'])]
    #[TestWith(['https://example.com\\@fcm.googleapis.com/1'])]
    #[TestWith(['https://example.com/#.push.apple.com/1'])]
    #[TestWith(['https://fcm.googleapis.com:8080/1'])]
    #[TestWith([['https://fcm.googleapis.com/1']])]
    #[TestWith([null])]
    public function test_address_outside_the_known_push_services_is_refused(mixed $endpoint): void
    {
        $address = ['endpoint' => $endpoint] + $this->phoneAddress();

        $response = $this->actingAs($this->createRider())->postJson('/api/notifications/phone', $address);

        $response->assertUnprocessable();
        $this->assertSame(0, PushSubscription::count());
    }

    #[TestWith([['p256dh' => 'short', 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA']])]
    #[TestWith([['auth' => 'AAAAAAAAAAAAAAAAAAAAAA']])]
    #[TestWith(['text'])]
    public function test_address_without_proper_keys_is_refused(mixed $keys): void
    {
        $address = ['keys' => $keys] + $this->phoneAddress();

        $response = $this->actingAs($this->createRider())->postJson('/api/notifications/phone', $address);

        $response->assertUnprocessable();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_guest_cannot_save_or_remove_an_address(): void
    {
        $this->givePhone($this->createRider());

        $on = $this->postJson('/api/notifications/phone', $this->phoneAddress('https://fcm.googleapis.com/fcm/send/2'));
        $off = $this->postJson('/api/notifications/phone/off', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/phone-1']);

        $on->assertUnauthorized();
        $off->assertUnauthorized();
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_phone_belongs_to_the_last_person_who_turned_alerts_on(): void
    {
        [$first, $second] = [$this->createRider(), $this->createRider()];
        $this->givePhone($first);

        $response = $this->actingAs($second)->postJson('/api/notifications/phone', $this->phoneAddress());

        $response->assertOk();
        $this->assertSame([0, 1], [$first->pushSubscriptions()->count(), $second->pushSubscriptions()->count()]);
    }

    public function test_one_person_keeps_only_the_ten_newest_phones(): void
    {
        $rider = $this->createRider();
        foreach (range(1, 10) as $number) {
            $this->givePhone($rider, "https://fcm.googleapis.com/fcm/send/{$number}");
        }

        $response = $this->actingAs($rider)->postJson('/api/notifications/phone', $this->phoneAddress('https://fcm.googleapis.com/fcm/send/11'));

        $response->assertOk();
        $phones = $rider->pushSubscriptions()->orderBy('id')->pluck('endpoint');
        $this->assertCount(10, $phones);
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/2', 'https://fcm.googleapis.com/fcm/send/11'], [$phones->first(), $phones->last()]);
    }

    public function test_turning_alerts_off_forgets_only_this_phone_of_this_person(): void
    {
        [$rider, $other] = [$this->createRider(), $this->createRider()];
        $this->givePhone($rider);
        $this->givePhone($rider, 'https://fcm.googleapis.com/fcm/send/tablet');
        $this->givePhone($other, 'https://fcm.googleapis.com/fcm/send/other');

        $own = $this->actingAs($rider)->postJson('/api/notifications/phone/off', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/phone-1']);
        $foreign = $this->postJson('/api/notifications/phone/off', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/other']);

        $own->assertOk();
        $foreign->assertOk();
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/tablet'], $rider->pushSubscriptions()->pluck('endpoint')->all());
        $this->assertSame(1, $other->pushSubscriptions()->count());
    }

    public function test_signing_out_ends_the_alerts_on_this_phone_only(): void
    {
        $rider = $this->createRider();
        $this->givePhone($rider);
        $this->givePhone($rider, 'https://fcm.googleapis.com/fcm/send/tablet');

        $response = $this->actingAs($rider)->post('/logout', ['phone_address' => 'https://fcm.googleapis.com/fcm/send/phone-1']);

        $response->assertRedirect('/');
        $this->assertGuest();
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/tablet'], $rider->pushSubscriptions()->pluck('endpoint')->all());
    }

    #[TestWith([[]])]
    #[TestWith([['phone_address' => '']])]
    #[TestWith([['phone_address' => ['x']]])]
    public function test_signing_out_works_without_a_usable_address(array $form): void
    {
        $response = $this->actingAs($this->createRider())->post('/logout', $form);

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_suspending_an_account_ends_the_alerts_on_all_its_phones(): void
    {
        [$driver, $rider] = [$this->createDriver(), $this->createRider()];
        $this->givePhone($driver);
        $this->givePhone($driver, 'https://fcm.googleapis.com/fcm/send/tablet');
        $this->givePhone($rider, 'https://fcm.googleapis.com/fcm/send/rider');

        $this->app->make(AccountSuspensionService::class)->suspend($driver, $this->createAdmin());

        $this->assertSame([0, 1], [$driver->pushSubscriptions()->count(), $rider->pushSubscriptions()->count()]);
    }

    public function test_first_google_sign_in_forgets_the_phones_of_whoever_made_the_account_before(): void
    {
        $account = $this->createRider(['email' => 'owner@example.com', 'google_id' => null]);
        $this->givePhone($account);
        Socialite::fake('google', GoogleUser::fake(['email_verified' => true, 'id' => 'google-1', 'email' => 'owner@example.com']));

        $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($account);
        $this->assertSame(0, $account->pushSubscriptions()->count());
    }
}
