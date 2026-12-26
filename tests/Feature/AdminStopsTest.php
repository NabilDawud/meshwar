<?php

namespace Tests\Feature;

use App\Models\AdminAction;
use App\Models\DriverRoute;
use App\Models\StopStatus;
use App\Services\GazetteerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class AdminStopsTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string PORT = 'ميناء غزة - شارع الرشيد';

    public function test_admin_sees_every_stop_with_its_state_and_the_day_it_was_checked(): void
    {
        $this->markStops(['rafah_crossing' => 'closed', 'gaza_netzarim' => 'warning']);
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin');

        $response->assertOk()->assertSeeInOrder(['مغلقة', 'معبر رفح البري', '2026-12-25', 'تحذير', '2026-12-25', 'مفتوحة', self::PORT]);
    }

    public function test_question_before_closing_a_stop_says_how_many_people_it_affects(): void
    {
        $route = $this->portRoute();
        $rider = $this->createRider();
        $this->createBooking($rider, $route, ['dropoff_stop' => self::PORT]);
        $this->createBooking($rider, $route, ['dropoff_stop' => self::PORT, 'travel_date' => today()->addDay()]);
        $this->createBooking($this->createRider(), $route, ['dropoff_stop' => self::PORT, 'travel_date' => today()->subDay()]);
        $this->createBooking($this->createRider(), $route, ['dropoff_stop' => 'دوار النصيرات']);
        $this->actingAs($this->createAdmin());

        $response = $this->get('/admin/stops/gaza_seaport/closed');

        $response->assertOk()
            ->assertSee(self::PORT)
            ->assertViewHas('driversAffected', 1)
            ->assertViewHas('ridersAffected', 1);
        $this->assertDatabaseEmpty('stop_statuses');
    }

    public function test_stop_closed_by_the_admin_disappears_and_riders_get_a_reason_that_is_true(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->actingAs($this->createAdmin());

        $response = $this->change('gaza_seaport', 'closed', '2027-01-09');

        $response->assertRedirect(route('admin.stops'))->assertSessionHasNoErrors();
        $this->assertNotContains('gaza_seaport', $this->getJson('/api/gazetteer')->json('landmarks.*.id'));
        $this->assertSame(
            'محطة «'.self::PORT.'» مغلقة الآن. آخر فحص: 2027-01-09.',
            app(GazetteerService::class)->closedReason(self::PORT),
        );
    }

    public function test_stop_marked_with_a_warning_stays_in_use_and_shows_the_day_of_the_check(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->actingAs($this->createAdmin());

        $this->change('gaza_seaport', 'warning', '2027-01-09')->assertSessionHasNoErrors();

        $port = collect($this->getJson('/api/gazetteer')->json('landmarks'))->firstWhere('id', 'gaza_seaport');
        $this->assertSame('warning', $port['status']);
        $this->assertSame('2027-01-09', app(GazetteerService::class)->warningsCheckedOn());
    }

    public function test_stop_closed_by_the_admin_comes_back_when_reopened(): void
    {
        $this->actingAs($this->createAdmin());
        $this->change('gaza_seaport', 'closed', today()->toDateString());

        $this->change('gaza_seaport', 'open', today()->toDateString())->assertSessionHasNoErrors();

        $port = collect($this->getJson('/api/gazetteer')->json('landmarks'))->firstWhere('id', 'gaza_seaport');
        $this->assertSame(self::PORT, $port['name_ar']);
        $this->assertArrayNotHasKey('status', $port);
    }

    #[TestWith(['open'])]
    #[TestWith(['warning'])]
    public function test_stop_inside_the_danger_area_reopens_after_a_second_confirmation(string $status): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->markStops(['rafah_crossing' => 'closed']);
        $this->actingAs($this->createAdmin());

        $response = $this->change('rafah_crossing', $status, '2027-01-10', dangerChecked: true);

        $response->assertSessionHasNoErrors();
        $this->assertNull(app(GazetteerService::class)->closedReason('معبر رفح البري'));
    }

    #[TestWith(['open'])]
    #[TestWith(['warning'])]
    public function test_stop_inside_the_danger_area_stays_closed_without_a_second_confirmation(string $status): void
    {
        $this->markStops(['rafah_crossing' => 'closed']);
        $this->actingAs($this->createAdmin());

        $response = $this->change('rafah_crossing', $status, today()->toDateString());

        $response->assertSessionHasErrors('danger_checked');
        $this->assertDatabaseEmpty('stop_statuses');
        $this->assertDatabaseEmpty('admin_actions');
    }

    public function test_stop_the_admin_opened_and_closed_again_keeps_the_danger_reason(): void
    {
        $this->markStops(['rafah_crossing' => 'closed']);
        $this->actingAs($this->createAdmin());
        $this->change('rafah_crossing', 'open', today()->toDateString(), dangerChecked: true);

        $this->change('rafah_crossing', 'closed', today()->toDateString())->assertSessionHasNoErrors();

        $this->assertSame(
            'أوقفنا محطة «معبر رفح البري» لأن الخريطة تضعها داخل منطقة عسكرية خطرة.',
            app(GazetteerService::class)->closedReason('معبر رفح البري'),
        );
    }

    public function test_question_before_reopening_a_stop_in_the_danger_area_leaves_the_check_date_to_the_admin(): void
    {
        $this->markStops(['rafah_crossing' => 'closed']);
        $this->actingAs($this->createAdmin());

        $danger = $this->get('/admin/stops/rafah_crossing/open');
        $normal = $this->get('/admin/stops/gaza_seaport/closed');

        $danger->assertOk()->assertSee('name="danger_checked"', escape: false)->assertViewHas('suggestedDate', null);
        $normal->assertOk()->assertDontSee('name="danger_checked"', escape: false)->assertViewHas('suggestedDate', now('Asia/Gaza')->toDateString());
    }

    public function test_days_to_choose_go_from_today_back_to_the_last_check(): void
    {
        $this->travelTo('2026-12-27 09:00:00');
        $this->markStops(['gaza_seaport' => 'warning']);
        $this->actingAs($this->createAdmin());

        $page = $this->get('/admin/stops/gaza_seaport/closed');

        $page->assertOk()->assertViewHas('daysToChoose', ['2026-12-27' => 'اليوم', '2026-12-26' => 'أمس', '2026-12-25' => '2026-12-25']);
    }

    #[TestWith([null, 'missing'])]
    #[TestWith(['2027-01-11', 'after today'])]
    #[TestWith(['2026-12-24', 'before the last check'])]
    #[TestWith(['10/01/2027', 'in another format'])]
    public function test_check_date_that_cannot_be_right_is_refused(?string $date, string $why): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->markStops(['gaza_seaport' => 'warning']);
        $this->actingAs($this->createAdmin());

        $response = $this->change('gaza_seaport', 'closed', $date);

        $response->assertSessionHasErrors('checked_on');
        $this->assertDatabaseEmpty('stop_statuses');
        $this->assertDatabaseEmpty('admin_actions');
    }

    /**
     * It is already tomorrow in Gaza for the last hours of a day on the server's clock.
     */
    public function test_check_date_follows_the_calendar_in_gaza(): void
    {
        $this->travelTo('2027-01-10 23:30:00');
        $this->actingAs($this->createAdmin());

        $response = $this->change('gaza_seaport', 'closed', '2027-01-11');

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stop_statuses', ['stop_id' => 'gaza_seaport', 'status' => 'closed']);
    }

    public function test_every_change_on_the_same_day_makes_phones_drop_their_older_list(): void
    {
        $this->markStops(['rafah_crossing' => 'closed']);
        $this->actingAs($this->createAdmin());
        $versions = [app(GazetteerService::class)->lastCheckedOn()];

        foreach (['09:00:00' => 'closed', '09:00:01' => 'warning', '23:30:00' => 'open'] as $time => $status) {
            $this->travelTo("2026-12-25 {$time}");
            $this->change('gaza_seaport', $status, '2026-12-25')->assertSessionHasNoErrors();
            $versions[] = app(GazetteerService::class)->lastCheckedOn();
        }

        $this->assertSame(['2026-12-25', '2026-12-25 09:00:00', '2026-12-25 09:00:01', '2026-12-25 23:30:00'], $versions);
        $this->get('/')->assertSee("stopsCheckedOn: '2026-12-25 23:30:00'", escape: false);
    }

    public function test_newer_check_of_the_map_wins_over_an_older_change_by_the_admin(): void
    {
        $olderChange = new StopStatus(['stop_id' => 'inside', 'status' => 'open', 'checked_on' => '2026-12-26']);
        $olderChange->updated_at = '2026-12-26 08:00:00';

        $gazetteer = new GazetteerService([
            ['id' => 'inside', 'name_ar' => 'في الداخل', 'status' => 'closed', 'status_checked_on' => '2027-02-01'],
        ], [$olderChange]);

        $this->assertCount(0, $gazetteer->stops());
        $this->assertSame('2027-02-01', $gazetteer->lastCheckedOn());
    }

    public function test_change_is_logged_with_the_old_and_the_new_state(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $this->markStops(['gaza_seaport' => 'warning']);
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $this->change('gaza_seaport', 'closed', '2027-01-09');

        $this->assertDatabaseCount('admin_actions', 1);
        $this->assertDatabaseHas('admin_actions', [
            'admin_id' => $admin->id,
            'action' => 'stop_status',
            'subject' => self::PORT,
            'before' => 'تحذير، فحص 2026-12-25',
            'after' => 'مغلقة، فحص 2027-01-09',
            'created_at' => '2027-01-10 09:00:00',
        ]);
        $this->get('/admin/log')->assertOk()->assertSeeInOrder([self::PORT, 'تحذير، فحص 2026-12-25', 'مغلقة، فحص 2027-01-09', '2027-01-10 11:00']);
    }

    public function test_sending_the_same_change_twice_is_logged_once(): void
    {
        $this->actingAs($this->createAdmin());

        $this->change('gaza_seaport', 'closed', today()->toDateString());
        $this->change('gaza_seaport', 'closed', today()->toDateString())->assertRedirect(route('admin.stops'));

        $this->assertDatabaseCount('admin_actions', 1);
    }

    #[TestWith(['update'])]
    #[TestWith(['delete'])]
    public function test_log_entries_cannot_be_changed_or_deleted(string $attempt): void
    {
        $this->actingAs($this->createAdmin());
        $this->change('gaza_seaport', 'closed', today()->toDateString());
        $entry = AdminAction::sole();

        try {
            $attempt === 'update' ? $entry->update(['after' => 'شيء آخر']) : $entry->delete();
            $this->fail('The log entry was changed.');
        } catch (LogicException) {
            $this->assertSame('مغلقة، فحص '.today()->toDateString(), AdminAction::sole()->after);
        }
    }

    #[TestWith(['no_such_stop', 'closed'])]
    #[TestWith(['gaza_seaport', 'exploded'])]
    public function test_unknown_stop_or_state_is_a_404(string $stop, string $status): void
    {
        $this->actingAs($this->createAdmin());

        $question = $this->get("/admin/stops/{$stop}/{$status}");
        $change = $this->change($stop, $status, today()->toDateString());

        $question->assertNotFound();
        $change->assertNotFound();
        $this->assertDatabaseEmpty('stop_statuses');
    }

    /**
     * On the live site each request reads the stops again, so the test forgets them after a change.
     */
    private function change(string $stop, string $status, ?string $date, bool $dangerChecked = false): TestResponse
    {
        $response = $this->post("/admin/stops/{$stop}/{$status}", ['checked_on' => $date, ...($dangerChecked ? ['danger_checked' => '1'] : [])]);
        $this->app->forgetInstance(GazetteerService::class);

        return $response;
    }

    private function portRoute(): DriverRoute
    {
        return $this->createRoute($this->createDriver(), ['stops' => [
            ['order' => 1, 'name' => 'دير البلح', 'lat' => 31.4170, 'lng' => 34.3500, 'fare_ils' => 0],
            ['order' => 2, 'id' => 'gaza_seaport', 'name' => self::PORT, 'lat' => 31.527, 'lng' => 34.433, 'fare_ils' => 12],
        ]]);
    }
}
