<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * Another website can be slow, blocked or changed, so the app brings every script, style and font itself.
 */
class OwnFilesTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['/'])]
    #[TestWith(['/plan'])]
    #[TestWith(['/login'])]
    public function test_public_page_loads_scripts_and_styles_only_from_mishwar(string $address): void
    {
        $response = $this->get($address);

        $response->assertOk();
        $this->assertSame([], $this->outsideFiles((string) $response->getContent()));
    }

    #[TestWith(['/driver'])]
    #[TestWith(['/driver/route'])]
    public function test_driver_page_loads_scripts_and_styles_only_from_mishwar(string $address): void
    {
        $driver = $this->createDriver();
        $this->createRoute($driver);

        $response = $this->actingAs($driver)->get($address);

        $response->assertOk();
        $this->assertSame([], $this->outsideFiles((string) $response->getContent()));
    }

    public function test_no_script_fetches_a_program_or_font_from_another_website(): void
    {
        $sources = collect([...File::allFiles(resource_path()), ...File::allFiles(public_path('js')), public_path('sw.js')]);

        $borrowing = $sources
            ->filter(fn (string $file): bool => preg_match('#https?://[^\s\'"]*(unpkg|jsdelivr|cdnjs|googleapis|gstatic|bunny)\.#', File::get($file)) === 1)
            ->map(fn (string $file): string => basename($file))
            ->values()
            ->all();

        $this->assertSame([], $borrowing);
    }

    /**
     * @return list<string>
     */
    private function outsideFiles(string $page): array
    {
        preg_match_all('#<script[^>]+src="([^"]+)"|<link[^>]+rel="(?:stylesheet|preconnect|preload|modulepreload)"[^>]*href="([^"]+)"|<link[^>]+href="([^"]+)"[^>]*rel="(?:stylesheet|preconnect|preload|modulepreload)"#', $page, $matches, PREG_SET_ORDER);

        return collect($matches)
            ->map(fn (array $match): string => (string) collect($match)->skip(1)->first(fn (string $address): bool => $address !== ''))
            ->reject(fn (string $address): bool => str_starts_with($address, '/') && ! str_starts_with($address, '//') || str_starts_with($address, url('/')))
            ->values()
            ->all();
    }
}
