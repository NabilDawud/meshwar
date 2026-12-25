<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireAdmin;
use App\Models\DemoMode;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['guest'])]
    #[TestWith(['rider'])]
    #[TestWith(['driver'])]
    #[TestWith(['account without a role'])]
    #[TestWith(['account without a phone'])]
    #[TestWith(['suspended rider'])]
    public function test_everyone_but_the_admin_gets_a_404_on_every_admin_address(string $visitor): void
    {
        $target = $this->createRider(['name' => 'راكب مستهدف']);
        $this->visitAs($visitor);

        foreach ($this->adminAddresses($target) as [$method, $address]) {
            $response = $this->call($method, $address, ['checked_on' => today()->toDateString(), 'danger_checked' => '1']);

            $this->assertSame(404, $response->status(), "{$method} {$address}");
        }

        $this->assertNull($target->refresh()->suspended_at);
        $this->assertDatabaseEmpty('stop_statuses');
        $this->assertDatabaseEmpty('admin_actions');
        $this->assertFalse(DemoMode::sole()->is_on);
    }

    #[TestWith(['text/html'])]
    #[TestWith(['application/json'])]
    public function test_a_hidden_admin_address_answers_exactly_like_an_address_that_does_not_exist(string $format): void
    {
        config(['app.debug' => false]);
        $this->actingAs($this->createRider());

        $hidden = $this->get('/admin', ['Accept' => $format]);
        $missing = $this->get('/nimda', ['Accept' => $format]);

        $hidden->assertNotFound();
        $this->assertSame($missing->getContent(), str_replace('admin', 'nimda', $hidden->getContent()));
    }

    /**
     * Laravel skips the form token in tests, so the order is checked here: a guest's form must get a 404, not a 419.
     */
    public function test_admin_check_runs_before_the_form_token_is_read(): void
    {
        // The web server's kernel is what puts the checks in order
        $this->app->make(Kernel::class);

        foreach ($this->adminRoutes() as $route) {
            $checks = Router::gatherRouteMiddleware($route);

            $adminCheck = array_search(RequireAdmin::class, $checks, true);
            $tokenCheck = array_search(PreventRequestForgery::class, $checks, true);

            $this->assertIsInt($adminCheck, $route->uri());
            $this->assertIsInt($tokenCheck, $route->uri());
            $this->assertLessThan($tokenCheck, $adminCheck, $route->uri());
        }
    }

    #[TestWith(['/admin'])]
    #[TestWith(['/admin/accounts'])]
    #[TestWith(['/admin/demo'])]
    #[TestWith(['/admin/log'])]
    public function test_admin_opens_each_page_and_no_browser_keeps_a_copy(string $page): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->get($page);

        $response->assertOk()->assertSee('لوحة الإدارة');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_admin_gets_a_404_for_an_admin_address_that_does_not_exist(): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin/unknown');

        $response->assertNotFound();
    }

    public function test_profile_form_cannot_make_anyone_an_admin(): void
    {
        $rider = $this->createRider();
        $this->actingAs($rider);

        $response = $this->post('/profile', ['name' => 'اسم جديد', 'phone' => '0599000001', 'is_admin' => '1']);

        $response->assertRedirect(route('profile.show'));
        $this->assertSame('اسم جديد', $rider->refresh()->name);
        $this->assertFalse($rider->is_admin);
    }

    public function test_role_choice_cannot_make_anyone_an_admin(): void
    {
        $newcomer = $this->createRider(['role' => null, 'phone' => null]);
        $this->actingAs($newcomer);

        $response = $this->post('/auth/role-choice', ['role' => 'rider', 'phone' => '0599000001', 'is_admin' => '1']);

        $response->assertRedirect();
        $this->assertSame('rider', $newcomer->refresh()->role);
        $this->assertFalse($newcomer->is_admin);
    }

    /**
     * The forms above already drop the field. This holds for every form that is added later.
     */
    public function test_admin_access_and_suspension_are_never_saved_along_with_other_account_data(): void
    {
        $rider = $this->createRider();
        $rider->forceFill(['suspended_at' => '2026-12-25 09:00:00'])->save();

        $rider->update(['name' => 'اسم جديد', 'is_admin' => true, 'suspended_at' => null]);

        $rider->refresh();
        $this->assertSame('اسم جديد', $rider->name);
        $this->assertFalse($rider->is_admin);
        $this->assertNotNull($rider->suspended_at);
    }

    public function test_only_the_admin_sees_a_link_to_the_admin_page(): void
    {
        $admin = $this->createAdmin();
        $rider = $this->createRider();

        $adminProfile = $this->actingAs($admin)->get('/profile');
        $riderProfile = $this->actingAs($rider)->get('/profile');

        $adminProfile->assertOk()->assertSee(route('admin.stops'));
        $riderProfile->assertOk()->assertDontSee('/admin');
    }

    public function test_account_data_never_says_who_the_admin_is(): void
    {
        $admin = $this->createAdmin();

        $data = $admin->toArray();

        $this->assertArrayNotHasKey('is_admin', $data);
        $this->assertArrayNotHasKey('suspended_at', $data);
    }

    public function test_server_command_makes_a_google_account_the_admin_and_logs_it(): void
    {
        $owner = $this->createRider(['name' => 'صاحب الموقع', 'email' => 'owner@example.com', 'google_id' => 'google-owner']);

        $this->artisan('meshwar:admin', ['email' => 'owner@example.com'])->assertSuccessful()->run();

        $this->assertTrue($owner->refresh()->is_admin);
        $this->assertSame('rider', $owner->role);
        $this->assertDatabaseHas('admin_actions', ['action' => 'admin_granted', 'subject' => "صاحب الموقع (#{$owner->id})"]);
    }

    public function test_server_command_leaves_only_one_admin(): void
    {
        $previous = $this->createAdmin();
        $owner = $this->createRider(['email' => 'owner@example.com', 'google_id' => 'google-owner']);

        $this->artisan('meshwar:admin', ['email' => 'owner@example.com'])->assertSuccessful()->run();

        $this->assertSame([$owner->id], User::where('is_admin', true)->pluck('id')->all());
        $this->assertDatabaseHas('admin_actions', ['action' => 'admin_removed', 'subject' => "{$previous->name} (#{$previous->id})"]);
    }

    #[TestWith([['google_id' => null], false])]
    #[TestWith([['google_id' => 'google-owner', 'email' => 'other@example.com'], false])]
    #[TestWith([['google_id' => 'google-owner'], true])]
    public function test_server_command_refuses_an_account_that_cannot_sign_in(array $account, bool $suspended): void
    {
        $user = $this->createRider(['email' => 'owner@example.com', ...$account]);
        $user->forceFill(['suspended_at' => $suspended ? now() : null])->save();

        $this->artisan('meshwar:admin', ['email' => 'owner@example.com'])->assertFailed()->run();

        $this->assertFalse($user->refresh()->is_admin);
        $this->assertDatabaseEmpty('admin_actions');
    }

    public function test_server_command_takes_admin_access_away(): void
    {
        $admin = $this->createAdmin();

        $this->artisan('meshwar:admin', ['email' => $admin->email, '--remove' => true])->assertSuccessful()->run();

        $this->assertFalse($admin->refresh()->is_admin);
        $this->actingAs($admin)->get('/admin')->assertNotFound();
    }

    public function test_taking_admin_access_from_another_account_leaves_the_admin_alone(): void
    {
        $admin = $this->createAdmin();
        $rider = $this->createRider(['google_id' => 'google-rider']);

        $this->artisan('meshwar:admin', ['email' => $rider->email, '--remove' => true])->assertSuccessful()->run();

        $this->assertTrue($admin->refresh()->is_admin);
        $this->assertDatabaseEmpty('admin_actions');
    }

    private function visitAs(string $visitor): void
    {
        if ($visitor === 'guest') {
            return;
        }

        $account = match ($visitor) {
            'rider' => $this->createRider(),
            'driver' => $this->createDriver(),
            'account without a role' => $this->createRider(['role' => null, 'phone' => null]),
            'account without a phone' => $this->createRider(['phone' => null]),
            'suspended rider' => $this->createSuspendedRider(),
        };

        $this->actingAs($account);
    }

    private function createSuspendedRider(): User
    {
        $rider = $this->createRider();
        $rider->forceFill(['suspended_at' => now()])->save();

        return $rider;
    }

    /**
     * Every admin address with every way to call it, read from the app itself, so a new one is covered at once.
     *
     * @return list<array{string, string}>
     */
    private function adminAddresses(User $account): array
    {
        $values = ['{stop}' => 'gaza_seaport', '{status}' => 'closed', '{account}' => (string) $account->id, '{change}' => 'suspend', '{state}' => 'on', '{any?}' => 'unknown'];

        return $this->adminRoutes()
            ->flatMap(fn (Route $route): array => array_map(
                fn (string $method): array => [$method, '/'.strtr($route->uri(), $values)],
                ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
            ))
            ->push(['POST', '/admin'])
            ->all();
    }

    /**
     * @return Collection<int, Route>
     */
    private function adminRoutes(): Collection
    {
        $routes = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'admin'));

        $this->assertGreaterThanOrEqual(10, $routes->count());

        return $routes->values();
    }
}
