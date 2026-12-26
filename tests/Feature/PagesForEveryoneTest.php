<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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
        'admin' => ['/admin', '/admin/stops/{stop}/warning', '/admin/accounts', '/admin/demo', '/admin/log'],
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

    #[DataProvider('pages')]
    public function test_page_lets_people_zoom_in(string $visitor, string $address): void
    {
        $viewport = $this->open($visitor, $address)->querySelector('meta[name=viewport]')->getAttribute('content');

        $this->assertStringNotContainsString('user-scalable', $viewport);
        $this->assertStringNotContainsString('maximum-scale', $viewport);
    }

    #[DataProvider('pages')]
    public function test_page_takes_its_colours_and_text_sizes_from_the_shared_style(string $visitor, string $address): void
    {
        $html = $this->open($visitor, $address)->saveHtml();

        preg_match_all('/[\w:-]*-(?:slate|gray|teal|amber|rose|emerald|indigo|blue|red)-\d+|\btext-xs\b|\btext-\[\d+px\]|\bfont-mono\b/', $html, $ownStyle);
        $this->assertSame([], array_values(array_unique($ownStyle[0])));
    }

    /**
     * The sign in front of a stop near a danger area stays, because a list of choices can't hold a drawn icon.
     */
    #[DataProvider('pages')]
    public function test_page_has_drawn_icons_and_no_emoji(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{23E9}-\x{23FA}\x{2B50}]/u', str_replace('⚠️', '', $page->saveHtml()), $emoji);
        $unknown = $this->describe($page, 'svg use[href]', fn (Element $use): bool => $page->querySelector('symbol'.$use->getAttribute('href')) === null);
        $this->assertSame([], array_values(array_unique($emoji[0])));
        $this->assertSame([], $unknown);
    }

    /**
     * The phone draws date and time fields itself, in Arabic digits or with AM and PM.
     */
    #[DataProvider('pages')]
    public function test_page_has_no_date_or_time_field_drawn_by_the_phone(string $visitor, string $address): void
    {
        $page = $this->open($visitor, $address);

        $this->assertCount(0, $page->querySelectorAll('input[type=date], input[type=time], input[type=datetime-local]'));
    }

    /**
     * @param  list<string>  $expected
     */
    #[TestWith(['visitor', '/', ['الرئيسية', 'المخطط', 'تسجيل الدخول']])]
    #[TestWith(['rider', '/', ['الرئيسية', 'المخطط', 'حجوزاتي', 'مشوار خاص', 'رحلاتي']])]
    #[TestWith(['driver', '/driver', ['رحلتي', 'الركاب', 'الطلبات', 'الجدول', 'المزيد']])]
    public function test_tabs_at_the_bottom_are_what_people_use_most(string $visitor, string $address, array $expected): void
    {
        $page = $this->open($visitor, $address);

        $tabs = array_map(fn (Element $tab): string => trim($tab->textContent), iterator_to_array($page->querySelectorAll('nav > a, nav > button')));
        $this->assertSame($expected, $tabs);
        $this->assertCount(1, $page->querySelectorAll('nav [aria-current=page]'));
    }

    public function test_menu_of_a_driver_leads_to_everything_without_a_tab(): void
    {
        $page = $this->open('driver', '/driver');

        $links = array_map(fn (Element $link): string => $link->getAttribute('href'), iterator_to_array($page->querySelectorAll('[role=dialog][aria-labelledby=menu-title] a')));
        foreach (['driver.route', 'driver.vehicle', 'driver.history', 'profile.show', 'home', 'rides.plan'] as $name) {
            $this->assertContains(route($name), $links);
        }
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

        if (str_contains($address, '{request}') || str_contains($address, '{offer}')) {
            $request = $this->createSpecialRequest($user);
            $address = strtr($address, [
                '{request}' => $request->id,
                '{offer}' => $this->createOffer($request, $this->createDriver())->id,
            ]);
        }

        $address = str_replace('{stop}', 'gaza_seaport', $address);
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
