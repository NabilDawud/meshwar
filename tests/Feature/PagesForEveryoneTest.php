<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * What every page owes people who can't see it well, use a keyboard, or read from right to left.
 */
class PagesForEveryoneTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const array PAGES = [
        'visitor' => ['/', '/plan', '/login'],
        'rider' => ['/', '/plan', '/bookings', '/requests', '/requests/{request}', '/chat/{offer}', '/trips', '/profile'],
        'driver' => ['/driver', '/driver/schedule', '/driver/route', '/driver/route?new=1', '/driver/vehicle', '/driver/manifest', '/driver/offers', '/driver/history', '/profile'],
        'admin' => ['/admin', '/admin/accounts', '/admin/demo', '/admin/log'],
    ];

    /**
     * @var array<string, ?User>
     */
    private array $users = [];

    private const string CONTROLS = 'button, a, input, select, textarea, summary, label';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        foreach (self::PAGES as $visitor => $addresses) {
            foreach ($addresses as $address) {
                yield "{$visitor} {$address}" => [$visitor, $address];
            }
        }
    }

    #[DataProvider('pages')]
    public function test_page_has_one_main_heading(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        $this->assertCount(1, $page->querySelectorAll('h1'));
    }

    #[DataProvider('pages')]
    public function test_every_field_has_a_label_that_belongs_to_it(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        $withoutLabel = $this->describe($page, 'input:not([type=hidden]), select, textarea', function (Element $field) use ($page): bool {
            $label = $field->hasAttribute(':id')
                ? "label[\\:for=\"{$field->getAttribute(':id')}\"]"
                : "label[for=\"{$field->getAttribute('id')}\"]";

            return ! $this->hasName($field) && $field->closest('label') === null && $page->querySelector($label) === null;
        });

        $this->assertSame([], $withoutLabel);
    }

    #[DataProvider('pages')]
    public function test_everything_that_can_be_tapped_is_a_real_control(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        $tappable = $this->describe($page, '[\@click]:not([aria-hidden=true])', fn (Element $element): bool => ! $element->matches(self::CONTROLS));

        $this->assertSame([], $tappable);
    }

    #[DataProvider('pages')]
    public function test_every_button_with_only_a_symbol_has_a_name(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        $nameless = $this->describe($page, 'button, a', fn (Element $control): bool => ! $this->hasName($control)
            && $control->querySelector('[x-text]') === null
            && ! $control->hasAttribute('x-text')
            && ! preg_match('/\p{L}/u', $control->textContent));

        $this->assertSame([], $nameless);
    }

    #[DataProvider('pages')]
    public function test_no_arrow_points_against_the_reading_direction(string $visitor, string $address): void
    {
        $html = $this->open($visitor, $address)->saveHtml();

        $this->assertStringNotContainsString('➔', $html);
        $this->assertStringNotContainsString('&lt;-&gt;', $html);
        $this->assertStringNotContainsString("' → '", $html);
    }

    public function test_every_page_has_its_own_title(): void
    {
        $titles = [];

        foreach (self::pages() as $name => [$visitor, $address]) {
            $titles[$name] = $this->open($visitor, $address)->title;
        }

        $byAddress = array_map(array_unique(...), array_reduce(
            array_keys($titles),
            fn (array $all, string $name): array => array_merge_recursive($all, [explode(' ', $name)[1] => [$titles[$name]]]),
            [],
        ));
        $this->assertSame([], array_filter($byAddress, fn (array $ofOnePage): bool => count($ofOnePage) > 1));
        $this->assertCount(count($byAddress), array_unique(array_merge(...array_values($byAddress))));
        foreach ($titles as $title) {
            $this->assertStringEndsWith(' - مشوار', $title);
        }
    }

    /**
     * What Alpine repeats or adds later stands inside <template>. As plain elements it can be searched like the rest.
     */
    private function open(string $visitor, string $address): HTMLDocument
    {
        $user = $this->signIn($visitor);

        if (str_contains($address, '{')) {
            $request = $this->createSpecialRequest($user);
            $address = strtr($address, [
                '{request}' => $request->id,
                '{offer}' => $this->createOffer($request, $this->createDriver())->id,
            ]);
        }

        $html = $this->get($address)->assertOk()->getContent();

        return HTMLDocument::createFromString(str_replace(['<template', '</template'], ['<div', '</div'], $html), LIBXML_NOERROR);
    }

    private function signIn(string $visitor): ?User
    {
        $user = $this->users[$visitor] ??= match ($visitor) {
            'visitor' => null,
            'rider' => $this->createRider(),
            'admin' => $this->createAdmin(),
            'driver' => $this->createRoute($this->createDriver())->driver,
        };

        $user === null ? Auth::logout() : $this->actingAs($user);

        return $user;
    }

    private function hasName(Element $element): bool
    {
        return $element->hasAttribute('aria-label') || $element->hasAttribute(':aria-label') || $element->hasAttribute('aria-labelledby');
    }

    /**
     * @param  callable(Element): bool  $isWrong
     * @return list<string>
     */
    private function describe(HTMLDocument $page, string $selector, callable $isWrong): array
    {
        $wrong = array_filter(iterator_to_array($page->querySelectorAll($selector)), $isWrong);

        return array_values(array_map(
            fn (Element $element): string => mb_substr(preg_replace('/\s+/', ' ', $element->ownerDocument->saveHtml($element)), 0, 160),
            $wrong,
        ));
    }
}
