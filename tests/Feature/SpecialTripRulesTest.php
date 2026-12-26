<?php

namespace Tests\Feature;

use App\Models\SpecialOffer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class SpecialTripRulesTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string NEW_REQUEST = 'طلب مشوار خاص على خطك 🚕';

    public function test_driver_whose_route_passes_both_places_is_told_about_a_new_request_once(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $this->createRoute($driver, ['name' => 'خط ثانٍ']);
        $rider = $this->createRider();

        $this->postRequest($rider)->assertCreated();
        $this->postRequest($rider)->assertOk()->assertJsonPath('already_synced', true);

        $notice = $driver->notifications()->sole();
        $this->assertSame(self::NEW_REQUEST, $notice->data['title']);
        $this->assertSame('/driver/offers', $notice->data['action_url']);
        $this->assertStringContainsString('من دير البلح إلى ميناء غزة', $notice->data['message']);
        $this->assertStringNotContainsString($rider->phone, json_encode($notice->data));
    }

    public function test_driver_is_told_about_a_request_in_the_other_direction_with_only_a_part_of_the_name(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);

        $this->postRequest($this->createRider(), ['origin_name' => 'غزة', 'destination_name' => 'دير البلح - البلد'])->assertCreated();

        $this->assertSame(1, $driver->notifications()->count());
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $vehicle
     */
    #[TestWith([['destination_name' => 'رفح'], []])]
    #[TestWith([['destination_name' => 'دير البلح'], []])]
    #[TestWith([['origin_name' => 'د', 'destination_name' => 'غ'], []])]
    #[TestWith([['seats_needed' => 8], []])]
    #[TestWith([[], ['status' => 'maintenance']])]
    public function test_driver_who_cannot_take_the_trip_is_not_told(array $request, array $vehicle): void
    {
        $driver = $this->createDriver($vehicle);
        $this->createRoute($driver);

        $this->postRequest($this->createRider(), $request)->assertCreated();

        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_driver_of_a_one_way_route_is_not_told_about_a_request_back(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver, ['is_two_way' => false]);

        $this->postRequest($this->createRider(), ['origin_name' => 'ميناء غزة', 'destination_name' => 'دير البلح'])->assertCreated();

        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_rider_who_posts_and_cancels_again_and_again_does_not_flood_the_drivers(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $rider = $this->createRider();

        foreach (range(1, 7) as $number) {
            $id = $this->postRequest($rider, ['client_mutation_id' => "request-{$number}"])->assertCreated()->json('request.id');
            $this->postJson("/api/requests/{$id}/cancel")->assertOk();
        }

        $this->assertSame(5, $driver->notifications()->count());
    }

    public function test_suspended_driver_is_not_told_about_a_new_request(): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);
        $driver->forceFill(['suspended_at' => now()])->save();

        $this->postRequest($this->createRider())->assertCreated();

        $this->assertSame(0, $driver->notifications()->count());
    }

    public function test_request_form_suggests_the_open_stops_of_the_app(): void
    {
        $this->markStops(['gaza_seaport' => 'closed', 'gaza_al_nabulsi' => 'warning']);

        $response = $this->actingAs($this->createRider())->get(route('rides.requests'));

        $response->assertOk()
            ->assertSee('<option value="دوار النابلسي - شارع الرشيد" label="⚠️', escape: false)
            ->assertDontSee('<option value="ميناء غزة - شارع الرشيد"', escape: false);
    }

    /**
     * @param  array<string, mixed>|null  $vehicle
     */
    #[TestWith([null, 'أضف مركبتك أولاً، ثم قدّم عرضك.'])]
    #[TestWith([['status' => 'maintenance'], 'مركبتك في الصيانة. غيّر حالتها أولاً، ثم قدّم عرضك.'])]
    #[TestWith([['seat_count' => 1], 'مقاعد مركبتك لا تكفي. المطلوب: 2، وفي مركبتك: 1.'])]
    public function test_offer_needs_a_working_vehicle_with_enough_seats(?array $vehicle, string $reason): void
    {
        $driver = $this->createDriver($vehicle ?? []);
        if ($vehicle === null) {
            Vehicle::query()->delete();
        }
        $request = $this->createSpecialRequest($this->createRider());

        $response = $this->actingAs($driver)->postJson("/api/requests/{$request->id}/offers", ['price_ils' => 50]);

        $response->assertUnprocessable()->assertJsonPath('error', $reason);
        $this->assertSame(0, SpecialOffer::count());
    }

    public function test_vehicle_with_exactly_enough_seats_can_offer(): void
    {
        $request = $this->createSpecialRequest($this->createRider());

        $response = $this->actingAs($this->createDriver(['seat_count' => 2]))->postJson("/api/requests/{$request->id}/offers", ['price_ils' => 50]);

        $response->assertCreated();
        $this->assertSame('50.00', SpecialOffer::sole()->price_ils);
    }

    public function test_offer_is_not_accepted_when_its_price_changed_after_the_rider_read_it(): void
    {
        $rider = $this->createRider();
        $offer = $this->createOffer($this->createSpecialRequest($rider), $this->createDriver());
        $offer->update(['price_ils' => 500]);

        $response = $this->accept($rider, $offer, ['price_ils' => 40]);

        $response->assertUnprocessable()->assertJsonPath('error', 'تغيّر سعر هذا العرض. السعر الآن 500 ₪، وكان 40 ₪ عندما قرأته.');
        $this->assertSame(['open', null, 'pending'], [$offer->request->fresh()->status, $offer->request->fresh()->accepted_offer_id, $offer->fresh()->status]);
        $this->assertSame(0, $offer->driver->notifications()->count());
    }

    public function test_offer_is_not_accepted_without_the_price_the_rider_read(): void
    {
        $rider = $this->createRider();
        $offer = $this->createOffer($this->createSpecialRequest($rider), $this->createDriver());

        $response = $this->accept($rider, $offer, []);

        $response->assertUnprocessable()->assertJsonPath('message', 'حدّث الصفحة لترى سعر العرض الآن، ثم اقبله.');
        $this->assertSame('open', $offer->request->fresh()->status);
    }

    public function test_offer_with_the_price_the_rider_read_is_accepted(): void
    {
        $rider = $this->createRider();
        $offer = $this->createOffer($this->createSpecialRequest($rider), $this->createDriver());
        $offer->update(['price_ils' => 45.5]);

        $response = $this->accept($rider, $offer, ['price_ils' => 45.5]);

        $response->assertOk()->assertJsonPath('request.status', 'accepted');
        $this->assertSame('accepted', $offer->fresh()->status);
    }

    public function test_accepted_tab_lists_only_the_drivers_own_trips_that_are_still_to_do(): void
    {
        $driver = $this->createDriver();
        $rider = $this->createRider();
        $own = $this->createSpecialRequest($rider);
        $this->createOffer($own, $driver, 'accepted');
        $lost = $this->createSpecialRequest($rider);
        $this->createOffer($lost, $driver, 'rejected');
        $this->createOffer($lost, $this->createDriver(), 'accepted');
        $done = $this->createSpecialRequest($rider);
        $this->createOffer($done, $driver, 'accepted');
        $done->update(['status' => 'completed']);

        $response = $this->actingAs($driver)->getJson('/api/requests?page=1&tab=accepted');

        $response->assertOk()
            ->assertJsonPath('requests.*.id', [$own->id])
            ->assertJsonPath('accepted_jobs_count', 1);
    }

    #[TestWith([4.99])]
    #[TestWith([5000.01])]
    public function test_price_outside_the_limits_is_refused(float $price): void
    {
        $request = $this->createSpecialRequest($this->createRider());

        $response = $this->actingAs($this->createDriver())->postJson("/api/requests/{$request->id}/offers", ['price_ils' => $price]);

        $response->assertUnprocessable()->assertJsonValidationErrors('price_ils');
        $this->assertSame(0, SpecialOffer::count());
    }

    public function test_offers_page_names_the_servers_limits_and_starts_without_a_price(): void
    {
        $response = $this->actingAs($this->createDriver())->get(route('driver.offers'));

        $response->assertOk()
            ->assertSee('من 5 إلى 5000 ₪')
            ->assertSee('price < 5 || price > 5000', escape: false)
            ->assertDontSee('70,', escape: false);
    }

    public function test_request_page_only_promises_what_the_app_does(): void
    {
        $rider = $this->createRider();
        $request = $this->createSpecialRequest($rider);

        $response = $this->actingAs($rider)->get("/requests/{$request->id}");

        $response->assertOk()
            ->assertSee('نخبر السائقين الذين يمر خطهم بالمكانين')
            ->assertDontSee('يتم إشعار السائقين المتواجدين');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function postRequest(User $rider, array $changes = []): TestResponse
    {
        return $this->actingAs($rider)->postJson('/api/requests', [
            'origin_name' => 'دير البلح',
            'destination_name' => 'ميناء غزة',
            'departure_date' => today()->addDay()->toDateString(),
            'departure_window' => 'صباحاً',
            'seats_needed' => 2,
            'client_mutation_id' => 'request-1',
            ...$changes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function accept(User $rider, SpecialOffer $offer, array $body): TestResponse
    {
        return $this->actingAs($rider)->postJson("/api/requests/{$offer->request_id}/offers/{$offer->id}/accept", $body);
    }
}
