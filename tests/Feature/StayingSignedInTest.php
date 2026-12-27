<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\ComesBackLikeAPhone;
use Tests\CreatesTransitData;
use Tests\TestCase;

class StayingSignedInTest extends TestCase
{
    use ComesBackLikeAPhone;
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_person_who_comes_back_within_two_weeks_is_still_signed_in(): void
    {
        $rider = $this->createRider(['google_id' => 'google-1']);
        $this->signInOnPhone($rider);

        $this->travel(13)->days();
        $firstReturn = $this->fromPhone('get', '/profile');
        $this->travel(13)->days();
        $secondReturn = $this->fromPhone('get', '/profile');

        $firstReturn->assertOk()->assertSee($rider->name);
        $secondReturn->assertOk()->assertSee($rider->name);
    }

    public function test_person_who_stays_away_longer_than_two_weeks_has_to_sign_in_again(): void
    {
        $this->signInOnPhone($this->createRider(['google_id' => 'google-1']));

        $this->travel(15)->days();
        $response = $this->fromPhone('get', '/profile');

        $response->assertRedirect('/login');
    }

    public function test_phone_keeps_the_sign_in_cookie_for_two_weeks(): void
    {
        $this->freezeSecond();

        $response = $this->signInOnPhone($this->createRider(['google_id' => 'google-1']));

        $this->assertSame(now()->addDays(14)->getTimestamp(), $response->getCookie((string) config('session.cookie'))?->getExpiresTime());
    }

    public function test_signing_out_ends_the_session_at_once(): void
    {
        $rider = $this->createRider(['google_id' => 'google-1']);
        $this->signInOnPhone($rider);
        $cookieBeforeSigningOut = $this->sessionCookie;

        $this->fromPhone('post', '/logout');
        $this->sessionCookie = $cookieBeforeSigningOut;
        $response = $this->fromPhone('get', '/profile');

        $response->assertRedirect('/login');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $rider->id)->count());
    }

    /**
     * A phone asks for the stops in the background, so on weak internet the answer can come after somebody has signed in.
     * With a cookie it would put the visitor's session back.
     */
    public function test_late_answer_with_the_stops_cannot_end_a_new_sign_in(): void
    {
        $response = $this->get('/api/gazetteer');

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertSame([], $response->headers->getCookies());
    }
}
