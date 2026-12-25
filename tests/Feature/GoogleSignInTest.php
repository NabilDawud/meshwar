<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_google_always_asks_which_account_to_use(): void
    {
        config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret', 'services.google.redirect' => '/auth/google/callback']);

        $response = $this->get('/auth/google');

        $response->assertRedirectContains('https://accounts.google.com/')
            ->assertRedirectContains('prompt=select_account');
    }

    #[TestWith(['/register'])]
    #[TestWith(['/forgot-password'])]
    #[TestWith(['/reset-password'])]
    #[TestWith(['/two-factor-challenge'])]
    #[TestWith(['/passkeys/login'])]
    #[TestWith(['/user/confirm-password'])]
    public function test_password_and_passkey_addresses_return_404(string $address): void
    {
        $response = $this->post($address, ['email' => 'rider@example.com', 'password' => 'password']);

        $response->assertNotFound();
    }

    public function test_login_page_does_not_accept_a_password(): void
    {
        $rider = $this->createRider(['password' => 'password']);

        $response = $this->post('/login', ['email' => $rider->email, 'password' => 'password']);

        $response->assertMethodNotAllowed();
        $this->assertGuest();
    }

    public function test_registering_someone_elses_email_first_does_not_open_their_account(): void
    {
        $credentials = ['email' => 'owner@example.com', 'password' => 'chosen-by-someone-else'];
        $this->post('/register', [...$credentials, 'name' => 'Someone else', 'password_confirmation' => $credentials['password']]);
        $this->post('/logout');

        $this->signInWithGoogle(['id' => 'google-1', 'email' => 'owner@example.com']);
        $this->assertAuthenticated();
        $this->post('/logout');
        $this->post('/login', $credentials);

        $this->assertGuest();
    }

    public function test_first_google_sign_in_closes_every_old_way_into_an_account_with_that_email(): void
    {
        $account = User::factory()->create([
            'email' => 'owner@example.com',
            'name' => 'Someone else',
            'role' => 'driver',
            'phone' => '0599999999',
            'remember_token' => 'old-token',
        ]);
        $this->createSession('old-session', $account);
        DB::table('passkeys')->insert(['user_id' => $account->id, 'name' => 'Old key', 'credential_id' => 'old', 'credential' => '{}']);

        $response = $this->signInWithGoogle(['id' => 'google-1', 'email' => 'owner@example.com', 'name' => 'The owner']);

        $response->assertRedirect(route('role.choice'));
        $account->refresh();
        $this->assertSame('google-1', $account->google_id);
        $this->assertSame('The owner', $account->name);
        $this->assertNull($account->password);
        $this->assertNull($account->role);
        $this->assertNull($account->phone);
        $this->assertNotSame('old-token', $account->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertDatabaseMissing('passkeys', ['user_id' => $account->id]);
    }

    public function test_google_sign_in_is_refused_when_google_has_not_verified_the_email(): void
    {
        $account = User::factory()->create(['email' => 'owner@example.com']);

        $response = $this->signInWithGoogle(['id' => 'google-1', 'email' => 'owner@example.com', 'email_verified' => false]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($account->fresh()->google_id);
        $this->get('/login')->assertSee('لم يؤكد Google بريدك الإلكتروني بعد');
    }

    public function test_google_sign_in_is_refused_when_the_email_belongs_to_another_google_account(): void
    {
        $account = $this->createRider(['email' => 'owner@example.com', 'google_id' => 'google-1']);

        $response = $this->signInWithGoogle(['id' => 'google-2', 'email' => 'owner@example.com']);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('google-1', $account->fresh()->google_id);
        $this->get('/login')->assertSee('هذا البريد مرتبط بحساب Google آخر');
    }

    public function test_returning_google_user_keeps_their_role_and_phone(): void
    {
        $rider = $this->createRider(['email' => 'rider@example.com', 'google_id' => 'google-1', 'phone' => '0599000001']);

        $response = $this->signInWithGoogle(['id' => 'google-1', 'email' => 'new-address@example.com', 'email_verified' => false]);

        $response->assertRedirect(route('rider.home'));
        $this->assertAuthenticatedAs($rider);
        $this->assertSame('0599000001', $rider->fresh()->phone);
        $this->assertSame('rider@example.com', $rider->fresh()->email);
    }

    public function test_signing_out_ends_the_session(): void
    {
        $response = $this->actingAs($this->createRider())->post('/logout');

        $response->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_two_factor_secrets_are_left_out_when_a_user_is_sent_as_json(): void
    {
        $user = User::factory()->create()->forceFill(['two_factor_secret' => 'secret', 'two_factor_recovery_codes' => 'codes']);

        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
    }

    public function test_migration_closes_old_ways_into_accounts_that_are_already_linked(): void
    {
        $withPassword = $this->createRider(['google_id' => 'google-1', 'remember_token' => 'old-token']);
        $googleOnly = $this->createRider(['google_id' => 'google-2', 'password' => null, 'remember_token' => 'own-token']);
        $this->createSession('old-session', $withPassword);
        $this->createSession('own-session', $googleOnly);

        (require database_path('migrations/2026_12_25_100000_clear_passwords_from_google_accounts.php'))->up();

        $this->assertNull($withPassword->fresh()->password);
        $this->assertNull($withPassword->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertSame('own-token', $googleOnly->fresh()->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => 'own-session']);
    }

    #[TestWith(['/auth/google/mock?role=driver'])]
    #[TestWith(['/api/qa-login?role=driver'])]
    public function test_demo_sign_in_returns_404_in_production_even_when_its_settings_are_on(string $address): void
    {
        $this->app['env'] = 'production';
        config(['app.qa_mode' => '1']);

        $response = $this->get($address);

        $response->assertNotFound();
        $this->assertGuest();
        $this->assertDatabaseEmpty('users');
    }

    public function test_login_page_has_no_demo_buttons_in_production(): void
    {
        $this->app['env'] = 'production';

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertDontSee('/auth/google/mock');
    }

    /**
     * @param  array<string, mixed>  $googleUser
     */
    private function signInWithGoogle(array $googleUser): TestResponse
    {
        Socialite::fake('google', GoogleUser::fake(['email_verified' => true, ...$googleUser]));

        return $this->get('/auth/google/callback');
    }

    private function createSession(string $id, User $user): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
}
