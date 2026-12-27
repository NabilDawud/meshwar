<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

/**
 * What the phone keeps is handled by a script, so these tests only check that every page carries it.
 * Two riders taking turns on one phone was checked by hand in a real browser.
 */
class SharedPhoneTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['/'])]
    #[TestWith(['/bookings'])]
    #[TestWith(['/requests'])]
    public function test_pages_name_the_account_that_owns_what_the_phone_saves(string $address): void
    {
        $rider = $this->createRider();

        $response = $this->actingAs($rider)->get($address);

        $response->assertOk()
            ->assertSee("account: '{$rider->id}'", escape: false)
            ->assertSee('@submit="phoneStorage.signOut($el) || $event.preventDefault()"', escape: false);
    }

    public function test_page_for_guests_names_no_account(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertSee("account: ''", escape: false);
    }

    public function test_pages_saved_for_offline_use_are_fetched_without_signing_in(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("new Request(address, { credentials: 'omit' })", $worker);
        $this->assertDoesNotMatchRegularExpression("#^\s*'/',#m", $worker);
    }

    public function test_one_failed_download_does_not_cost_the_phone_its_offline_page(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringNotContainsString('.addAll(', $worker, 'addAll saves nothing when a single file fails.');
    }
}
