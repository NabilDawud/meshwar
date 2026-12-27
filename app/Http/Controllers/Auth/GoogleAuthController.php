<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DriverRoute;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Send the visitor to Google, which always asks which account to use. Without that, a phone that
     * holds one Google account signs in with it at once, and nobody can choose another.
     */
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    /**
     * Handle the OAuth callback from Google.
     *
     * People are recognised by their Google ID. The email only counts on the first
     * sign-in, and only when Google says it has been verified.
     */
    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            return $this->refuseSignIn('فشل تسجيل الدخول باستخدام Google، يرجى المحاولة مرة أخرى.');
        }

        $user = User::firstWhere('google_id', $googleUser->getId());

        if ($user) {
            $user->update(['avatar' => $googleUser->getAvatar() ?? $user->avatar]);
        } else {
            if (! filter_var($googleUser->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return $this->refuseSignIn('لم يؤكد Google بريدك الإلكتروني بعد. أكّده من حساب Google ثم حاول مرة أخرى.');
            }

            $user = User::firstOrNew(['email' => $googleUser->getEmail()]);

            if ($user->google_id) {
                return $this->refuseSignIn('هذا البريد مرتبط بحساب Google آخر. سجّل الدخول بالحساب الذي استخدمته أول مرة.');
            }

            $this->startAccount($user, $googleUser);
        }

        if ($user->suspended_at !== null) {
            return $this->refuseSignIn(User::SUSPENDED);
        }

        Auth::login($user, remember: true);

        return $this->redirectBasedOnRole($user);
    }

    /**
     * Sign the user out and return them to the home screen.
     */
    public function logout(Request $request): RedirectResponse
    {
        // The next person on this phone must not get the alerts of this one
        if (is_string($address = $request->input('phone_address'))) {
            $request->user()->deletePushSubscription($address);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /**
     * Set up an account for a first-time Google user.
     *
     * The app has only ever offered Google sign-in, so an account that already has this email
     * but no Google ID was not made by its owner. Whoever made it must lose every way in.
     */
    private function startAccount(User $user, GoogleUser $googleUser): void
    {
        if ($user->exists) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('passkeys')->where('user_id', $user->id)->delete();
            $user->pushSubscriptions()->delete();
        }

        $user->forceFill([
            'name' => $googleUser->getName() ?? 'مستخدم مشوار',
            'google_id' => $googleUser->getId(),
            'avatar' => $googleUser->getAvatar(),
            'role' => null,
            'phone' => null,
            'password' => null,
            'remember_token' => null,
        ])->save();
    }

    /**
     * Return to the login page and say why the sign-in was refused.
     */
    private function refuseSignIn(string $reason): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['auth' => $reason]);
    }

    /**
     * Demo sign-in that simulates Google OAuth without network requests.
     * It works on a developer's machine and in tests only. No setting can open it on the live site.
     */
    public function mockLogin(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $role = $request->query('role', 'new'); // 'rider' | 'driver' | 'new'

        $email = $role === 'new'
            ? 'new-user-'.uniqid().'@example.com'
            : ($role === 'driver' ? 'demo-driver@meshwar.local' : 'demo-rider@meshwar.local');

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $role === 'driver' ? 'أحمد السائق' : ($role === 'rider' ? 'محمود الراكب' : 'مستخدم جديد'),
                'phone' => $role === 'driver' ? '0599123456' : ($role === 'rider' ? '0599654321' : null),
                'google_id' => 'mock-google-'.md5($email),
                'role' => $role === 'new' ? null : $role,
            ]
        );

        // If driver user was freshly created in mock, ensure driver has an active vehicle and route
        if ($role === 'driver' && ! $user->vehicle) {
            Vehicle::create([
                'driver_id' => $user->id,
                'type' => 'car',
                'seat_count' => 4,
                'license_plate' => 'غزة - 1020',
                'status' => 'active',
                'photos' => ['/images/sample-car.svg'],
            ]);

            DriverRoute::create([
                'driver_id' => $user->id,
                'name' => 'غزة (الرمال) ⇄ خانيونس (البلد)',
                'start_point' => 'ميدان فلسطين - غزة',
                'first_trip_time' => '07:00',
                'status' => 'on_route',
                'is_trip_active' => true,
                'last_latitude' => 31.5019,
                'last_longitude' => 34.4668,
                'last_landmark' => 'ميدان فلسطين',
                'last_position_at' => now(),
                'stops' => [
                    ['name' => 'ميدان فلسطين', 'lat' => 31.5019, 'lng' => 34.4668, 'order' => 1, 'fare_ils' => 0],
                    ['name' => 'دوار النصيرات', 'lat' => 31.4485, 'lng' => 34.3912, 'order' => 2, 'fare_ils' => 6],
                    ['name' => 'شارع جلال - وسط خان يونس', 'lat' => 31.344, 'lng' => 34.303, 'order' => 3, 'fare_ils' => 6],
                ],
            ]);
        }

        Auth::login($user, remember: true);

        return $this->redirectBasedOnRole($user);
    }

    /**
     * Determine next screen based on user role state.
     */
    protected function redirectBasedOnRole(User $user): RedirectResponse
    {
        if (empty($user->role)) {
            return redirect()->route('role.choice');
        }

        return $user->role === 'driver'
            ? redirect()->route('driver.dashboard')
            : redirect()->route('rider.home');
    }
}
