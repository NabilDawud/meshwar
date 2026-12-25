<?php

namespace Tests\Feature;

use App\Notifications\MishwarNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class TrustedLinksTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_false_forwarded_host_does_not_change_the_links_on_a_page(): void
    {
        $response = $this->get('/login', ['X-Forwarded-Host' => 'evil.example']);

        $response->assertOk();
        $response->assertDontSee('evil.example');
    }

    public function test_new_notification_saves_only_the_path_of_its_link(): void
    {
        $driver = $this->createDriver();
        $route = $this->createRoute($driver);

        $response = $this->actingAs($this->createRider())->postJson('/api/bookings', ['route_id' => $route->id, 'seats' => 1], ['X-Forwarded-Host' => 'evil.example']);

        $response->assertCreated();
        $this->assertSame('/driver/manifest?date='.today()->toDateString(), $driver->notifications()->sole()->data['action_url']);
    }

    #[TestWith(['https://evil.example/bookings?page=2', '/bookings?page=2'])]
    #[TestWith(['//evil.example/bookings', '/bookings'])]
    #[TestWith(['/\\evil.example', '/evil.example'])]
    #[TestWith(['https://evil.example//other.example', '/other.example'])]
    #[TestWith(['https://evil.example', '/'])]
    #[TestWith(['javascript:alert(1)', '/alert(1)'])]
    #[TestWith(['/bookings', '/bookings'])]
    #[TestWith([null, null])]
    public function test_link_saved_earlier_is_shown_without_any_website_name(?string $saved, ?string $shown): void
    {
        $rider = $this->createRider();
        $rider->notifications()->create([
            'id' => Str::uuid(),
            'type' => MishwarNotification::class,
            'data' => ['title' => 'إشعار', 'message' => 'نص', 'action_url' => $saved],
        ]);

        $response = $this->actingAs($rider)->getJson('/api/notifications');

        $response->assertOk()->assertJsonPath('notifications.0.action_url', $shown);
    }

    public function test_links_stay_secure_behind_the_servers_own_proxy(): void
    {
        $response = $this->get('/login', ['X-Forwarded-Proto' => 'https']);

        $response->assertSee('href="https://', escape: false);
        $response->assertDontSee('href="http://', escape: false);
    }

    #[TestWith(['172.17.0.1', '198.51.100.7'])]
    #[TestWith(['203.0.113.9', '203.0.113.9'])]
    public function test_visitor_address_is_only_taken_from_the_servers_own_proxy(string $sender, string $visitor): void
    {
        Route::get('/visitor-address', fn (Request $request) => $request->ip());

        $response = $this->withServerVariables(['REMOTE_ADDR' => $sender])->get('/visitor-address', ['X-Forwarded-For' => '198.51.100.7']);

        $response->assertContent($visitor);
    }
}
