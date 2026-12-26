<?php

namespace Tests\Feature;

use App\Services\RouteDriftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class StopPlacesTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    /**
     * The places as OpenStreetMap had them on 26 December 2026.
     */
    #[TestWith(['khan_younis_al_matahen', 31.3848, 34.34088, 'node/12497581001'])]
    #[TestWith(['gaza_al_jundi', 31.51979, 34.44414, 'node/5907842586'])]
    #[TestWith(['khan_younis_center_jalal', 31.34442, 34.30669, 'way/1226871317'])]
    #[TestWith(['gaza_seaport', 31.5262, 34.4304, 'node/2678815041'])]
    #[TestWith(['gaza_palestine_square', 31.50626, 34.4616, 'node/14189516474'])]
    #[TestWith(['gaza_al_saraya', 31.51447, 34.45081, 'node/9238527542'])]
    #[TestWith(['gaza_al_shifa', 31.5241, 34.44347, 'way/41253979'])]
    public function test_stop_is_where_the_map_has_it(string $id, float $lat, float $lng, string $osm): void
    {
        $stop = collect(File::json(base_path('data/gaza-gazetteer.json')))->firstWhere('id', $id);

        $this->assertSame([$lat, $lng, $osm], [$stop['lat'], $stop['lng'], $stop['osm']]);
    }

    public function test_every_link_to_the_map_can_be_opened(): void
    {
        $links = array_filter(array_column(File::json(base_path('data/gaza-gazetteer.json')), 'osm', 'id'));

        $this->assertNotEmpty($links);
        foreach ($links as $id => $link) {
            $this->assertMatchesRegularExpression('~^(node|way)/\d+$~', $link, $id);
        }
    }

    #[TestWith([['id' => 'gaza_seaport', 'name' => 'ميناء غزة - شارع الرشيد']])]
    #[TestWith([['name' => 'ميناء غزة - شارع الرشيد']])]
    public function test_route_saved_earlier_uses_the_corrected_place(array $stop): void
    {
        $this->createRoute($this->createDriver(), ['stops' => [
            ['name' => 'دير البلح', 'lat' => 31.417, 'lng' => 34.35, 'fare_ils' => 0],
            [...$stop, 'lat' => 31.527, 'lng' => 34.433, 'fare_ils' => 5],
        ]]);

        $response = $this->getJson('/api/rides/active-vehicles');

        $response->assertJsonPath('vehicles.0.stops.1.lat', 31.5262)
            ->assertJsonPath('vehicles.0.stops.1.lng', 34.4304)
            ->assertJsonPath('vehicles.0.stops.0.lat', 31.417);
    }

    public function test_vehicle_at_the_real_junction_is_on_its_route(): void
    {
        $route = $this->createRoute($this->createDriver(), [
            'stops' => [
                ['id' => 'khan_younis_al_matahen', 'name' => 'مفترق المطاحن - السطر الشرقي', 'lat' => 31.385, 'lng' => 34.3312, 'fare_ils' => 0],
                ['id' => 'khan_younis_center_jalal', 'name' => 'شارع جلال - وسط خان يونس', 'lat' => 31.344, 'lng' => 34.303, 'fare_ils' => 2],
            ],
            'is_trip_active' => true, 'last_latitude' => 31.3848, 'last_longitude' => 34.34088, 'last_position_at' => now(),
        ]);

        $drift = app(RouteDriftService::class)->checkDrift($route);

        $this->assertSame(0.0, $drift['distance_meters']);
    }
}
