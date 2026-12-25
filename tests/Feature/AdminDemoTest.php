<?php

namespace Tests\Feature;

use App\Models\AdminAction;
use App\Models\DemoBooking;
use App\Models\DemoMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class AdminDemoTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_admin_sees_that_the_demo_is_off_at_first_and_can_turn_it_on(): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin/demo');

        $response->assertOk()
            ->assertSee('السيارات التجريبية متوقفة')
            ->assertSee(route('admin.demo.confirm', 'on'))
            ->assertDontSee(route('admin.demo.confirm', 'off'));
    }

    #[TestWith(['on'])]
    #[TestWith(['off'])]
    public function test_question_changes_nothing_and_says_how_many_people_it_affects(string $state): void
    {
        $this->turnDemoOn();
        $rider = $this->createRider();
        $this->createDemoBooking($rider);
        $this->createDemoBooking($rider);
        $this->createDemoBooking($this->createRider());
        $this->actingAs($this->createAdmin());

        $response = $this->get("/admin/demo/{$state}");

        $response->assertOk()->assertViewHas('bookings', 3)->assertViewHas('people', 2);
        $this->assertTrue(DemoMode::sole()->is_on);
        $this->assertDatabaseCount('demo_bookings', 3);
        $this->assertDatabaseEmpty('admin_actions');
    }

    public function test_admin_turns_the_demo_on_and_the_log_keeps_it(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post('/admin/demo/on');

        $response->assertRedirect(route('admin.demo'));
        $this->assertCount(5, $this->getJson('/api/rides/active-vehicles')->json('demo_vehicles'));
        $line = AdminAction::sole();
        $this->assertSame($admin->id, $line->admin_id);
        $this->assertSame('تشغيل السيارات التجريبية أو إيقافها', $line->label);
        $this->assertSame(['متوقفة', 'تعمل'], [$line->before, $line->after]);
    }

    public function test_turning_the_demo_off_removes_the_cars_and_every_demo_booking(): void
    {
        $this->turnDemoOn();
        $this->createDemoBooking($this->createRider());
        $this->createDemoBooking($this->createRider());

        $response = $this->actingAs($this->createAdmin())->post('/admin/demo/off');

        $response->assertRedirect(route('admin.demo'));
        $this->getJson('/api/rides/active-vehicles')->assertJsonPath('demo_vehicles', []);
        $this->assertDatabaseEmpty('demo_bookings');
        $line = AdminAction::sole();
        $this->assertSame(['تعمل', 'متوقفة، حجوزات تجريبية حُذفت: 2'], [$line->before, $line->after]);
    }

    public function test_real_bookings_stay_when_the_demo_is_turned_off(): void
    {
        $this->turnDemoOn();
        $booking = $this->createBooking($this->createRider(), $this->createRoute($this->createDriver()));

        $this->actingAs($this->createAdmin())->post('/admin/demo/off');

        $this->assertSame('confirmed', $booking->refresh()->status);
    }

    public function test_pressing_twice_changes_and_logs_nothing_the_second_time(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->turnDemoOn();
        $this->createDemoBooking($this->createRider());
        $this->travelTo('2027-01-10 10:00:00');

        $this->actingAs($this->createAdmin())->post('/admin/demo/on')->assertRedirect(route('admin.demo'));

        $this->assertSame('2027-01-10 09:00:00', DemoMode::sole()->updated_at->toDateTimeString());
        $this->assertDatabaseCount('demo_bookings', 1);
        $this->assertDatabaseEmpty('admin_actions');
    }

    private function createDemoBooking(User $rider): DemoBooking
    {
        return DemoBooking::create([
            'rider_id' => $rider->id,
            'route_name' => 'من ميناء غزة إلى ميدان فلسطين',
            'travel_date' => today(),
            'seats' => 1,
            'pickup_stop' => 'ميناء غزة - شارع الرشيد',
            'dropoff_stop' => 'ميدان فلسطين (الساحة)',
            'fare_ils' => 3,
        ]);
    }
}
