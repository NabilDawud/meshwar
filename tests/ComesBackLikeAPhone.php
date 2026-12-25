<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

/**
 * Signs in for real and comes back with nothing but the cookie. `actingAs()` can't show when a session ends.
 */
trait ComesBackLikeAPhone
{
    private string $sessionCookie = '';

    protected function signInOnPhone(User $user): TestResponse
    {
        config(['session.driver' => 'database']);
        Socialite::fake('google', (new GoogleUser)->map(['id' => $user->google_id, 'email' => $user->email, 'name' => $user->name]));

        return $this->fromPhone('get', '/auth/google/callback');
    }

    /**
     * @param  'get'|'post'  $method
     */
    protected function fromPhone(string $method, string $address): TestResponse
    {
        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('auth.driver');

        $cookieName = (string) config('session.cookie');
        $response = $this->withCookies([$cookieName => $this->sessionCookie])->{$method}($address);
        $this->sessionCookie = $response->getCookie($cookieName)?->getValue() ?? $this->sessionCookie;

        return $response;
    }
}
