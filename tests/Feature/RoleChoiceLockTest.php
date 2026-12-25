<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class RoleChoiceLockTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_sending_the_first_time_form_again_changes_neither_role_nor_phone(): void
    {
        $rider = $this->createRider(['phone' => '0599000001']);

        $response = $this->actingAs($rider)->post('/auth/role-choice', ['role' => 'driver', 'phone' => '0569999999']);

        $response->assertRedirect(route('rider.home'));
        $this->assertSame('rider', $rider->fresh()->role);
        $this->assertSame('0599000001', $rider->fresh()->phone);
    }

    #[TestWith([null, null])]
    #[TestWith(['rider', null])]
    #[TestWith([null, '0599000001'])]
    public function test_api_answers_403_until_both_role_and_phone_are_saved(?string $role, ?string $phone): void
    {
        $route = $this->createRoute($this->createDriver());
        $user = User::factory()->create(['role' => $role, 'phone' => $phone]);

        $response = $this->actingAs($user)->postJson('/api/bookings', ['route_id' => $route->id]);

        $response->assertForbidden()->assertJsonPath('error', 'أكمل حسابك أولاً: اختر نوع الحساب وأضف رقم جوالك.');
        $this->assertDatabaseEmpty('bookings');
    }

    #[TestWith(['/api/rides/active-vehicles'])]
    #[TestWith(['/api/gazetteer'])]
    public function test_api_that_guests_can_use_stays_open_for_an_unfinished_account(string $address): void
    {
        $user = User::factory()->create(['role' => null, 'phone' => null]);

        $response = $this->actingAs($user)->getJson($address);

        $response->assertOk();
    }

    public function test_user_without_a_phone_is_asked_for_it_on_the_profile_page_and_can_then_continue(): void
    {
        $user = $this->createRider(['phone' => null]);

        $this->actingAs($user)->get('/bookings')->assertRedirect(route('profile.show'));
        $this->get('/profile')->assertOk()->assertSee('أضف رقم جوالك أولاً');
        $this->post('/profile', ['name' => 'محمود الراكب', 'phone' => '0599000001'])->assertRedirect(route('profile.show'));

        $this->get('/bookings')->assertOk();
    }
}
