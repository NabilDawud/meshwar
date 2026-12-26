<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiTransitAssistantService
{
    /**
     * Generate optional transit advice via Google Gemini API (free tier) or Anthropic Claude API.
     * Fully decoupled: returns deterministic advice when keys are absent or on network errors.
     *
     * @param  array<string, mixed>  $itinerary  Top proposed route itinerary
     * @param  string  $from  Origin point
     * @param  string  $to  Destination point
     * @return array<string, mixed>|null
     */
    public function generateAdvice(array $itinerary, string $from, string $to): ?array
    {
        return $this->askSparingly($this->buildPrompt($itinerary, $from, $to)) ?? [
            'enabled' => false,
            'provider' => 'deterministic_fallback',
            'tip' => $this->getDeterministicTip($itinerary, $from, $to),
        ];
    }

    /**
     * Ask the AI once a day about the same trip, however many people plan it. When it doesn't answer,
     * leave it alone for five minutes, so that nobody waits for it on every search.
     *
     * @return array<string, mixed>|null
     */
    private function askSparingly(string $prompt): ?array
    {
        $geminiKey = config('services.gemini.key');
        $anthropicKey = config('services.anthropic.key');

        if (empty($geminiKey) && empty($anthropicKey)) {
            return null;
        }

        $key = 'ai-tip:'.md5($prompt);
        $advice = Cache::get($key);

        if ($advice !== null || Cache::has('ai-tips-paused')) {
            return $advice;
        }

        // 1. Google Gemini (free tier default)
        if (! empty($geminiKey)) {
            $advice = $this->queryGemini($geminiKey, $prompt);
        }

        // 2. Anthropic Claude (if configured)
        if ($advice === null && ! empty($anthropicKey)) {
            $advice = $this->queryAnthropic($anthropicKey, $prompt);
        }

        if ($advice === null) {
            Cache::put('ai-tips-paused', true, now()->addMinutes(5));
        } else {
            Cache::put($key, $advice, now()->addDay());
        }

        return $advice;
    }

    /**
     * Call Google Gemini API (free tier model: gemini-3.5-flash-lite).
     *
     * @return array<string, mixed>|null
     */
    protected function queryGemini(string $apiKey, string $prompt): ?array
    {
        try {
            $model = config('services.gemini.model', 'gemini-3.5-flash-lite');

            $response = Http::timeout(6)
                ->connectTimeout(4)
                ->withOptions([
                    'force_ip_resolve' => 'v4',
                ])
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Expect' => '',
                    'x-goog-api-key' => $apiKey,
                ])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 100,
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                if ($text) {
                    return [
                        'enabled' => true,
                        'provider' => 'google_gemini',
                        'tip' => trim($text),
                    ];
                }
            }

            $this->logFailure('google_gemini', $response->status(), 'no tip in the answer');
        } catch (Throwable $e) {
            $this->logFailure('google_gemini', null, $e->getMessage());
        }

        return null;
    }

    /**
     * Call Anthropic Claude API. The model thinks before it answers, and that counts as part of the tokens. So the
     * limit is far above the length of a tip, and the tip is the text part of the answer, wherever it stands.
     *
     * @return array<string, mixed>|null
     */
    protected function queryAnthropic(string $apiKey, string $prompt): ?array
    {
        try {
            $response = Http::timeout(6)
                ->withOptions([
                    'force_ip_resolve' => 'v4',
                ])
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                    'Expect' => '',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => config('services.anthropic.model'),
                    'max_tokens' => 1024,
                    'output_config' => ['effort' => 'low'],
                    'messages' => [
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

            $stopReason = $response->json('stop_reason');
            $text = collect($response->json('content'))->pluck('text')->filter()->first();

            // A refusal is no tip, and neither is half a sentence
            if ($response->successful() && $text && ! in_array($stopReason, ['refusal', 'max_tokens'], true)) {
                return [
                    'enabled' => true,
                    'provider' => 'anthropic_claude',
                    'tip' => trim($text),
                ];
            }

            $this->logFailure('anthropic_claude', $response->status(), $response->json('error.type') ?? $stopReason ?? 'no tip in the answer');
        } catch (Throwable $e) {
            $this->logFailure('anthropic_claude', null, $e->getMessage());
        }

        return null;
    }

    /**
     * Riders get the fixed tip instead, so without this nobody would know that the AI never answers.
     */
    private function logFailure(string $provider, ?int $status, string $reason): void
    {
        Log::warning('The AI gave no trip tip', ['provider' => $provider, 'status' => $status, 'reason' => $reason]);
    }

    /**
     * Build the context prompt for the transit advisor.
     */
    protected function buildPrompt(array $itinerary, string $from, string $to): string
    {
        $isTransfer = ($itinerary['transfers'] ?? 0) > 0;
        $transferJunction = $itinerary['transfer_junction'] ?? '';
        $vehicleType = $itinerary['vehicle']['type_arabic'] ?? 'المركبة';

        $prompt = "أنت مساعد السفر الذكي لتطبيق مشوار في قطاع غزة. المسافر ينطلق من '{$from}' إلى '{$to}'. ";
        if ($isTransfer) {
            $prompt .= "الرحلة تتطلب تبديل مركبة عند '{$transferJunction}'. ";
        } else {
            $prompt .= "الرحلة مباشرة عبر {$vehicleType}. ";
        }
        $prompt .= 'اكتب نصيحة سريعة ومفيدة جداً للمسافر في جملة واحدة باللغة العربية (مثل التواجد مبكراً، أو مراعاة وقت التبديل). لا تزد عن 20 كلمة.';

        return $prompt;
    }

    /**
     * Provide helpful deterministic advice when AI key is not set or network is offline.
     */
    protected function getDeterministicTip(array $itinerary, string $from, string $to): string
    {
        if (($itinerary['transfers'] ?? 0) > 0) {
            $junction = $itinerary['transfer_junction'] ?? 'نقطة التبديل';

            return "نصيحة مشوار: الرحلة تتطلب تبديل مركبة عند {$junction}. جهّز الأجرة نقداً لكل مركبة، واسأل السائق الأول عن موعد الثانية.";
        }

        return 'نصيحة مشوار: رحلة مباشرة على الخط. كن عند نقطة الركوب مبكراً، وجهّز الأجرة نقداً.';
    }
}
