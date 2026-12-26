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

    /**
     * The Gaza City places Nabil chose, measured on OpenStreetMap on 26 December 2026.
     */
    #[TestWith(['gaza_al_abbas', 'مفترق العباس', 31.52294, 34.4402, 'node/6822300785'])]
    #[TestWith(['gaza_panda_mall', 'باندا مول', 31.52087, 34.4395, 'node/9388137984'])]
    #[TestWith(['gaza_al_ghafri', 'مفترق الغفري', 31.52272, 34.46045, 'node/4687759414'])]
    #[TestWith(['gaza_al_saroukh', 'مفترق الصاروخ - آخر الجلاء', 31.53336, 34.4729, 'node/7959661486'])]
    #[TestWith(['gaza_al_amn_al_aam', 'مفترق الأمن العام - شارع النصر', 31.53943, 34.46518, 'node/4594492389'])]
    #[TestWith(['gaza_al_oyoun_al_nasr', 'مفترق العيون - شارع النصر', 31.53365, 34.45896, 'node/504297432'])]
    #[TestWith(['gaza_al_oyoun_al_jalaa', 'مفترق العيون - شارع الجلاء', 31.52788, 34.46661, 'way/382968788'])]
    #[TestWith(['gaza_bahloul', 'مفترق بهلول - شارع النصر', 31.53652, 34.46186, 'node/4687760490'])]
    #[TestWith(['gaza_al_wahda_al_nasr', 'مفترق الوحدة مع النصر', 31.52259, 34.44571, 'node/9238526335'])]
    #[TestWith(['gaza_hamid', 'دوار حميد', 31.52983, 34.45203, 'node/7089583486'])]
    #[TestWith(['gaza_shuhada_sheikh_radwan', 'ميدان شهداء الشيخ رضوان', 31.53654, 34.46515, 'node/6210282585'])]
    #[TestWith(['gaza_sheikh_radwan_al_jalaa', 'مفترق الشيخ رضوان - الجلاء', 31.53024, 34.46929, 'node/4687667093'])]
    #[TestWith(['gaza_al_karama', 'مفترق الكرامة', 31.5447, 34.46757, 'node/504007626'])]
    #[TestWith(['gaza_dabit', 'مفترق ضبيط', 31.51631, 34.45298, 'node/504298181'])]
    #[TestWith(['gaza_al_shaabiya', 'مفترق الشعبية', 31.51021, 34.45974, 'node/9238565095'])]
    #[TestWith(['gaza_al_tayaran', 'مفترق الطيران', 31.5113, 34.44732, 'node/504282565'])]
    #[TestWith(['gaza_al_sinaa', 'مفترق الصناعة', 31.51258, 34.44478, 'node/8213848417'])]
    #[TestWith(['gaza_al_azhar', 'مفترق الأزهر - الجامعات', 31.51612, 34.4392, 'node/4362375791'])]
    #[TestWith(['gaza_ansar', 'دوار أنصار', 31.51856, 34.43528, 'node/4455269092'])]
    #[TestWith(['gaza_abu_mazen', 'دوار أبو مازن', 31.51426, 34.43155, 'node/6417135832'])]
    #[TestWith(['gaza_al_maliya', 'دوار المالية - تل الهوا', 31.51177, 34.43526, 'node/9121771937'])]
    #[TestWith(['gaza_al_quds_hospital', 'مستشفى القدس - تل الهوا', 31.50596, 34.43069, 'way/301761898'])]
    #[TestWith(['gaza_al_dahdouh', 'دوار الدحدوح - تل الهوا', 31.5009, 34.43396, 'way/297805870'])]
    #[TestWith(['gaza_roundabout_17', 'دوار 17 - شارع الرشيد', 31.51427, 34.42578, 'way/104429832'])]
    #[TestWith(['gaza_al_jarha', 'دوار الجرحى - شارع الرشيد', 31.54621, 34.455, 'node/6611730196'])]
    #[TestWith(['gaza_asqula', 'عسقولة', 31.50062, 34.45628, 'node/504263268'])]
    #[TestWith(['gaza_al_sidra', 'دوار السدرة', 31.50867, 34.46419, 'way/1021583249'])]
    public function test_well_known_place_in_gaza_city_can_be_chosen(string $id, string $name, float $lat, float $lng, string $osm): void
    {
        $response = $this->getJson('/api/gazetteer');

        $stop = $response->assertOk()->collect('landmarks')->firstWhere('id', $id);
        $this->assertSame([$name, 'غزة', $lat, $lng, $osm], [$stop['name_ar'], $stop['municipality'], $stop['lat'], $stop['lng'], $stop['osm']]);
    }

    /**
     * A search also accepts a part of a name, so a name inside another one would find the wrong stop.
     */
    public function test_no_stop_name_is_part_of_another_one(): void
    {
        $names = array_column(File::json(base_path('data/gaza-gazetteer.json')), 'name_ar', 'id');

        foreach ($names as $id => $name) {
            $this->assertSame([$id], array_keys(array_filter($names, fn (string $other): bool => str_contains($other, $name))));
        }
    }

    public function test_trip_between_two_junctions_with_the_same_first_name_uses_the_right_ones(): void
    {
        [$nasr, $jalaa] = ['مفترق العيون - شارع النصر', 'مفترق العيون - شارع الجلاء'];
        $this->actingAs($this->createDriver())->postJson('/api/driver/route', [
            'name' => 'خط العيون',
            'first_trip_time' => '07:00',
            'stops' => [
                ['order' => 1, 'id' => 'gaza_al_oyoun_al_nasr', 'name' => $nasr],
                ['order' => 2, 'id' => 'gaza_al_oyoun_al_jalaa', 'name' => $jalaa, 'fare_ils' => 2],
            ],
        ])->assertSuccessful();

        $response = $this->getJson('/api/rides/plan?'.http_build_query(['from' => $jalaa, 'to' => $nasr]));

        $response->assertJsonPath('found', true)
            ->assertJsonPath('itineraries.0.from_stop', $jalaa)
            ->assertJsonPath('itineraries.0.to_stop', $nasr);
    }

    /**
     * Gaza City has more stops than one group on a phone can show well.
     */
    public function test_every_stop_in_gaza_city_belongs_to_an_area(): void
    {
        $areas = collect(File::json(base_path('data/gaza-gazetteer.json')))->where('municipality', 'غزة')->countBy(fn (array $stop): string => $stop['area'] ?? 'none');

        $this->assertFalse($areas->has('none'));
        $this->assertLessThanOrEqual(12, $areas->max());
    }

    public function test_unknown_soldier_roundabout_also_shows_its_other_name(): void
    {
        $response = $this->getJson('/api/gazetteer');

        $this->assertSame('التشريعي', $response->collect('landmarks')->firstWhere('id', 'gaza_al_jundi')['also']);
    }

    #[TestWith(['/', 'rider'])]
    #[TestWith(['/plan', 'rider'])]
    #[TestWith(['/driver/route', 'driver'])]
    public function test_pages_show_the_stops_in_groups(string $page, string $role): void
    {
        $this->actingAs($role === 'driver' ? $this->createDriver() : $this->createRider());

        $response = $this->get($page);

        $response->assertOk()->assertSee('x-for="group in stopGroups(landmarks)"', escape: false);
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
