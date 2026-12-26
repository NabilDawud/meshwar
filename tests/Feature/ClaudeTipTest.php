<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesTransitData;
use Tests\TestCase;

class ClaudeTipTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    public function test_claude_is_asked_with_the_model_from_the_settings_and_room_to_think(): void
    {
        config(['services.anthropic.model' => 'claude-from-settings']);
        Http::fake(['*' => Http::response($this->answer())]);

        $this->planTrip()->assertJsonPath('ai_advice.provider', 'anthropic_claude');

        Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-from-settings'
            && $request['max_tokens'] >= 1024
            && $request['output_config'] === ['effort' => 'low']);
    }

    public function test_the_model_that_replaced_the_retired_one_is_the_default(): void
    {
        $this->assertSame('claude-haiku-5-5', config('services.anthropic.model'));
    }

    public function test_tip_is_the_text_after_the_thinking(): void
    {
        Http::fake(['*' => Http::response($this->answer())]);

        $response = $this->planTrip();

        $response->assertJsonPath('ai_advice.enabled', true)
            ->assertJsonPath('ai_advice.tip', 'احضر مبكراً');
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    #[DataProvider('answersWithoutATip')]
    public function test_answer_without_a_whole_tip_is_logged_and_the_rider_gets_the_fixed_tip(int $status, array $answer): void
    {
        Log::spy();
        Http::fake(['*' => Http::response($answer, $status)]);

        $response = $this->planTrip();

        $response->assertJsonPath('ai_advice.provider', 'deterministic_fallback');
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context['provider'] === 'anthropic_claude' && $context['status'] === $status,
        );
    }

    /**
     * @return array<string, array{int, array<string, mixed>}>
     */
    public static function answersWithoutATip(): array
    {
        return [
            'retired model' => [404, ['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'model']]],
            'only thinking' => [200, ['stop_reason' => 'max_tokens', 'content' => [['type' => 'thinking', 'thinking' => '']]]],
            'cut off' => [200, ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => 'احضر مبك']]]],
            'refused' => [200, ['stop_reason' => 'refusal', 'content' => [['type' => 'text', 'text' => 'لا']]]],
        ];
    }

    public function test_lost_connection_is_logged_without_the_key(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $response = $this->planTrip();

        $response->assertJsonPath('ai_advice.enabled', false);
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context['reason'] === 'timed out' && ! str_contains(json_encode($context), 'secret-key'),
        );
    }

    public function test_failed_gemini_request_is_logged_too(): void
    {
        config(['services.gemini.key' => 'secret-key', 'services.anthropic.key' => null]);
        Log::spy();
        Http::fake(['*' => Http::response('', 500)]);

        $this->planTrip()->assertJsonPath('ai_advice.enabled', false);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context['provider'] === 'google_gemini' && $context['status'] === 500,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => null, 'services.anthropic.key' => 'secret-key']);
    }

    /**
     * As the service answers: the thinking comes first, with its text left out.
     *
     * @return array<string, mixed>
     */
    private function answer(): array
    {
        return ['stop_reason' => 'end_turn', 'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'abc'],
            ['type' => 'text', 'text' => ' احضر مبكراً '],
        ]];
    }

    private function planTrip(): TestResponse
    {
        $this->createRoute($this->createDriver());

        return $this->getJson('/api/rides/plan?'.http_build_query(['from' => 'دير البلح', 'to' => 'ميناء غزة']))->assertOk();
    }
}
