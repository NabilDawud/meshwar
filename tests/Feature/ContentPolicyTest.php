<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class ContentPolicyTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['/', 200])]
    #[TestWith(['/login', 200])]
    #[TestWith(['/offline/home', 200])]
    #[TestWith(['/no-such-page', 404])]
    public function test_a_page_only_loads_from_the_app_the_map_and_google_pictures(string $address, int $status): void
    {
        $response = $this->get($address);

        $response->assertStatus($status);
        $policy = $this->policyOf($response);
        $this->assertSame("'self'", $policy['default-src']);
        $this->assertSame("'self' data: blob: https://*.googleusercontent.com", $policy['img-src']);
        $this->assertSame("'self' https://tile.openstreetmap.org", $policy['connect-src']);
        $this->assertSame("'self'", $policy['form-action']);
        $this->assertSame("'none'", $policy['object-src']);
        $this->assertSame("'none'", $policy['base-uri']);
        $this->assertSame("'none'", $policy['frame-ancestors']);
        $this->assertStringNotContainsString('unsafe-inline', $policy['script-src']);
    }

    public function test_the_admin_page_has_the_policy_too(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $this->assertScriptsAreAllowed($response);
    }

    public function test_the_scripts_of_a_page_carry_the_word_that_its_policy_allows(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertScriptsAreAllowed($response);
    }

    public function test_every_answer_allows_another_word(): void
    {
        $first = $this->policyOf($this->get('/'))['script-src'];
        $second = $this->policyOf($this->get('/'))['script-src'];

        $this->assertNotSame($first, $second);
    }

    public function test_an_answer_without_a_page_stays_small(): void
    {
        $response = $this->getJson('/api/gazetteer');

        $response->assertOk();
        $response->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_no_view_has_a_script_that_the_policy_would_block(): void
    {
        $blocked = [];

        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all('/<script(?![^>]*(?:\ssrc=|nonce="\{\{ Vite::cspNonce\(\) \}\}"))[^>]*>|\son[a-z]+="[^"]*"|javascript:/', $view->getContents(), $found);
            foreach ($found[0] as $script) {
                $blocked[] = $view->getRelativePathname().': '.trim($script);
            }
        }

        $this->assertSame([], $blocked);
    }

    private function assertScriptsAreAllowed(TestResponse $response): void
    {
        preg_match("/'nonce-([^']+)'/", $this->policyOf($response)['script-src'], $allowed);
        preg_match_all('/<script[^>]*>/', $response->getContent(), $scripts);

        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $script) {
            $this->assertMatchesRegularExpression('/ src="|nonce="'.preg_quote($allowed[1], '/').'"/', $script);
        }
    }

    /**
     * @return array<string, string> The allowed sources by directive
     */
    private function policyOf(TestResponse $response): array
    {
        $response->assertHeader('Content-Security-Policy');

        return collect(explode('; ', $response->headers->get('Content-Security-Policy')))
            ->mapWithKeys(fn (string $rule): array => [strtok($rule, ' ') => substr($rule, strlen(strtok($rule, ' ')) + 1)])
            ->all();
    }
}
