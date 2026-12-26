<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_guest_cannot_access_profile_page(): void
    {
        $response = $this->get('/profile');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_view_profile_page(): void
    {
        $user = User::factory()->create([
            'name' => 'محمد أحمد',
            'email' => 'mohammed@example.com',
            'phone' => '0599123456',
            'role' => 'rider',
        ]);

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertSee('محمد أحمد');
        $response->assertSee('0599123456');
        $response->assertSee('تعديل البيانات');
    }

    public function test_user_can_update_name_and_phone(): void
    {
        $user = User::factory()->create([
            'name' => 'اسم قديم',
            'phone' => '0599111111',
            'role' => 'driver',
        ]);

        $response = $this->actingAs($user)->post('/profile', [
            'name' => 'خالد السائق الجديد',
            'phone' => '0569222222',
        ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('status', 'تم تحديث بياناتك الشخصية بنجاح.');

        $user->refresh();
        $this->assertEquals('خالد السائق الجديد', $user->name);
        $this->assertEquals('0569222222', $user->phone);
    }

    public function test_name_and_phone_validation_enforces_rules(): void
    {
        $user = User::factory()->create([
            'name' => 'أحمد العاصي',
            'phone' => '0599111111',
            'role' => 'rider',
        ]);

        // Invalid phone and too short name
        $response = $this->actingAs($user)->post('/profile', [
            'name' => 'أ',
            'phone' => '12345',
        ]);

        $response->assertSessionHasErrors(['name', 'phone']);

        $user->refresh();
        $this->assertEquals('أحمد العاصي', $user->name);
    }

    public function test_user_cannot_update_profile_during_active_boarded_trip(): void
    {
        $rider = User::factory()->create([
            'name' => 'راكب المشوار',
            'phone' => '0599123456',
            'role' => 'rider',
        ]);

        $driver = User::factory()->create(['role' => 'driver', 'phone' => '0599654321']);
        $vehicle = Vehicle::create([
            'driver_id' => $driver->id,
            'type' => 'ajala',
            'seat_count' => 6,
            'license_plate' => 'غزة - 9876',
            'status' => 'active',
        ]);
        $route = DriverRoute::create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'name' => 'خط صلاح الدين',
            'start_point' => 'دوار العودة',
            'stops' => ['دوار العودة', 'مفترق النجار'],
            'first_trip_time' => '07:00',
            'status' => 'on_route',
            'is_trip_active' => true,
        ]);

        // Active boarded booking
        Booking::create([
            'rider_id' => $rider->id,
            'route_id' => $route->id,
            'pickup_name' => 'دوار الكويت',
            'pickup_lat' => 31.4800,
            'pickup_lng' => 34.4300,
            'dropoff_name' => 'دوار النجمة',
            'dropoff_lat' => 31.2800,
            'dropoff_lng' => 34.2500,
            'seats' => 1,
            'status' => 'boarded', // Live ride in progress
        ]);

        $response = $this->actingAs($rider)->post('/profile', [
            'name' => 'اسم آخر',
            'phone' => '0569999999',
        ]);

        $response->assertSessionHasErrors(['profile']);

        $rider->refresh();
        $this->assertEquals('راكب المشوار', $rider->name);
    }

    public function test_phone_update_is_rate_limited_to_three_times_in_24_hours(): void
    {
        $user = User::factory()->create([
            'name' => 'سامي يوسف',
            'phone' => '0599000000',
            'role' => 'rider',
        ]);

        // Change 1
        $this->actingAs($user)->post('/profile', [
            'name' => 'سامي يوسف',
            'phone' => '0599111111',
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();

        // Change 2
        $this->actingAs($user)->post('/profile', [
            'name' => 'سامي يوسف',
            'phone' => '0599222222',
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();

        // Change 3
        $this->actingAs($user)->post('/profile', [
            'name' => 'سامي يوسف',
            'phone' => '0599333333',
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertEquals('0599333333', $user->phone);

        // Change 4 (Exceeds limit of 3 in 24 hours)
        $response = $this->actingAs($user)->post('/profile', [
            'name' => 'سامي يوسف',
            'phone' => '0599444444',
        ]);

        $response->assertSessionHasErrors(['phone']);

        $user->refresh();
        $this->assertEquals('0599333333', $user->phone);
    }

    public function test_updating_name_only_does_not_consume_phone_rate_limit(): void
    {
        $user = User::factory()->create([
            'name' => 'الاسم الأصلي',
            'phone' => '0599000000',
            'role' => 'rider',
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $this->actingAs($user)->post('/profile', [
                'name' => "تعديل الاسم رقم {$i}",
                'phone' => '0599000000', // Unchanged phone
            ])->assertRedirect('/profile')->assertSessionHasNoErrors();
        }

        $user->refresh();
        $this->assertEquals('تعديل الاسم رقم 4', $user->name);
        $this->assertEquals('0599000000', $user->phone);
    }

    #[TestWith(['rider', 'لديك مشوار خاص اليوم من دير البلح إلى ميناء غزة. عدّل بياناتك بعد أن يؤكد السائق انتهاءه، أو بعد أن تلغيه.'])]
    #[TestWith(['driver', 'لديك مشوار خاص اليوم من دير البلح إلى ميناء غزة. اضغط «إنهاء المشوار بعد الوصول» في صفحة المشاوير الخاصة، ثم عدّل بياناتك.'])]
    public function test_special_trip_of_today_blocks_the_profile_and_the_message_says_how_to_finish_it(string $role, string $message): void
    {
        $offer = $this->createOffer($this->createSpecialRequest($this->createRider()), $this->createDriver(), 'accepted');
        $person = $role === 'rider' ? $offer->request->rider : $offer->driver;

        $response = $this->actingAs($person)->postJson('/profile', ['name' => 'اسم جديد', 'phone' => '0599000009']);

        $response->assertUnprocessable()->assertJsonPath('errors.profile.0', $message);
        $this->assertNotSame('اسم جديد', $person->fresh()->name);
    }

    #[TestWith(['rider', -1])]
    #[TestWith(['driver', -1])]
    #[TestWith(['rider', 1])]
    #[TestWith(['driver', 1])]
    public function test_special_trip_of_another_day_does_not_block_the_profile(string $role, int $daysFromToday): void
    {
        $request = $this->createSpecialRequest($this->createRider(), ['departure_date' => today()->addDays($daysFromToday)]);
        $offer = $this->createOffer($request, $this->createDriver(), 'accepted');
        $person = $role === 'rider' ? $request->rider : $offer->driver;

        $response = $this->actingAs($person)->postJson('/profile', ['name' => 'اسم جديد', 'phone' => '0599000009']);

        $response->assertOk();
        $this->assertSame('اسم جديد', $person->fresh()->name);
    }

    #[TestWith(['rider', 'أنت الآن في رحلة من دير البلح إلى ميناء غزة. عدّل بياناتك بعد أن يؤكد السائق وصولك.'])]
    #[TestWith(['driver', 'معك الآن راكب من دير البلح إلى ميناء غزة. أكّد وصوله في كشف الركاب، ثم عدّل بياناتك.'])]
    public function test_boarded_trip_of_today_blocks_the_profile_and_the_message_says_how_to_finish_it(string $role, string $message): void
    {
        [$rider, $driver] = [$this->createRider(), $this->createDriver()];
        $this->createBooking($rider, $this->createRoute($driver), ['status' => 'boarded']);

        $response = $this->actingAs($role === 'rider' ? $rider : $driver)->postJson('/profile', ['name' => 'اسم جديد', 'phone' => '0599000009']);

        $response->assertUnprocessable()->assertJsonPath('errors.profile.0', $message);
    }

    #[TestWith(['rider'])]
    #[TestWith(['driver'])]
    public function test_boarded_trip_that_nobody_finished_on_an_earlier_day_does_not_block_the_profile(string $role): void
    {
        [$rider, $driver] = [$this->createRider(), $this->createDriver()];
        $this->createBooking($rider, $this->createRoute($driver), ['status' => 'boarded', 'travel_date' => today()->subDay()]);
        $person = $role === 'rider' ? $rider : $driver;

        $response = $this->actingAs($person)->postJson('/profile', ['name' => 'اسم جديد', 'phone' => '0599000009']);

        $response->assertOk();
        $this->assertSame('اسم جديد', $person->fresh()->name);
    }
}
