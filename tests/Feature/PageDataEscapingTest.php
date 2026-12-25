<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class PageDataEscapingTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['/requests/abc'])]
    #[TestWith(['/requests/1;alert(1)'])]
    #[TestWith(['/chat/abc'])]
    #[TestWith(['/chat/1;alert(1)'])]
    public function test_returns_404_when_the_number_in_the_address_is_not_a_number(string $address): void
    {
        $response = $this->actingAs($this->createRider())->get($address);

        $response->assertNotFound();
    }

    public function test_vehicle_form_does_not_let_the_plate_close_its_own_text_value(): void
    {
        $driver = $this->createDriver(['license_plate' => "x' + alert(1) + '"]);

        $response = $this->actingAs($driver)->get('/driver/vehicle');

        $response->assertOk();
        $asTheBrowserReadsIt = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringNotContainsString("x' + alert(1) + '", $asTheBrowserReadsIt);
    }

    /**
     * Alpine runs x-data as code, so a plain Blade echo there can become code. Use the js directive.
     */
    public function test_no_page_puts_a_plain_echo_in_its_alpine_data(): void
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all('/x-data="([^"]*)"/', $view->getContents(), $attributes);

            foreach ($attributes[1] as $data) {
                $this->assertStringNotContainsString('{{', $data, $view->getRelativePathname());
            }
        }
    }

    /**
     * Names typed by drivers and riders must always reach the page as text, never as HTML.
     */
    public function test_no_page_builds_raw_html_from_data(): void
    {
        $sources = [
            ...File::allFiles(resource_path('views')),
            ...File::allFiles(resource_path('js')),
            ...File::allFiles(public_path('js')),
        ];

        foreach ($sources as $source) {
            $this->assertDoesNotMatchRegularExpression(
                '/setHTML\(|innerHTML|outerHTML|insertAdjacentHTML|document\.write|x-html|\{!!/',
                $source->getContents(),
                $source->getRelativePathname(),
            );
        }
    }
}
