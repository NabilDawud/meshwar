<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\ComesBackLikeAPhone;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * The pages a phone saves for the time without internet. What the phone does with them is tested in tests/js/offline-page.test.js.
 */
class OfflinePagesTest extends TestCase
{
    use ComesBackLikeAPhone;
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['home', 'بحث في رحلات ومركبات غزة'])]
    #[TestWith(['plan', 'مخطط الرحلات'])]
    #[TestWith(['bookings', 'حجوزاتي ومتابعة الرحلة'])]
    #[TestWith(['other', 'هذه الصفحة لا تعمل بدون إنترنت'])]
    public function test_saved_page_shows_its_own_content_and_says_that_there_is_no_internet(string $page, string $content): void
    {
        $response = $this->get("/offline/{$page}");

        $response->assertOk()->assertSee($content)->assertSee('لا يوجد إنترنت الآن');
    }

    #[TestWith(['/'])]
    #[TestWith(['/plan'])]
    public function test_page_from_the_server_does_not_say_that_there_is_no_internet(string $address): void
    {
        $response = $this->get($address);

        $response->assertOk()->assertDontSee('لا يوجد إنترنت الآن');
    }

    #[TestWith(['home'])]
    #[TestWith(['plan'])]
    #[TestWith(['bookings'])]
    #[TestWith(['other'])]
    public function test_saved_page_never_holds_the_name_of_the_person_who_is_signed_in(string $page): void
    {
        $rider = $this->createRider(['name' => 'سلمى الراكبة', 'google_id' => 'google-1']);
        $this->signInOnPhone($rider);

        $fromServer = $this->fromPhone('get', '/');
        $saved = $this->fromPhone('get', "/offline/{$page}");

        $fromServer->assertSee('سلمى الراكبة');
        $saved->assertOk()->assertDontSee('سلمى الراكبة')->assertSee("account: ''", escape: false);
    }

    #[TestWith(['home'])]
    #[TestWith(['bookings'])]
    public function test_saved_page_starts_no_session_and_offers_no_sign_in_that_could_not_work(string $page): void
    {
        $response = $this->get("/offline/{$page}");

        $this->assertSame([], $response->headers->getCookies());
        $response->assertOk()->assertDontSeeText('تسجيل الدخول')->assertDontSeeText('سجل لحجز مقعد');
    }

    #[TestWith(['home'])]
    #[TestWith(['bookings'])]
    public function test_saved_page_does_not_carry_the_day_it_was_saved_on(string $page): void
    {
        $response = $this->get("/offline/{$page}");

        $response->assertOk()->assertDontSee(today()->toDateString());
    }

    public function test_unknown_saved_page_returns_404(): void
    {
        $response = $this->get('/offline/profile');

        $response->assertNotFound();
    }

    public function test_phone_can_save_every_page_that_the_offline_worker_names(): void
    {
        preg_match_all('#/offline/\w+#', (string) file_get_contents(public_path('sw.js')), $named);

        $refused = collect($named[0])->unique()->reject(fn (string $address): bool => $this->get($address)->isOk());

        $this->assertCount(4, array_unique($named[0]));
        $this->assertSame([], $refused->values()->all());
    }

    public function test_every_deployment_makes_phones_save_the_pages_again(): void
    {
        config(['app.commit' => 'abc123']);

        $page = $this->get('/');
        $health = $this->getJson('/api/health');

        $page->assertSee("register('/sw.js?v=abc123')", escape: false);
        $health->assertExactJson(['ok' => true, 'commit' => 'abc123']);
    }
}
