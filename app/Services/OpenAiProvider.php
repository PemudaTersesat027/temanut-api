<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiProvider implements AiProvider
{
    public function reply(string $text, string $idempotencyKey): array
    {
        $key = config('services.openai.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('AI provider unavailable.');
        }
        $this->ensureSafe($key, $text);
        $response = Http::withToken($key)->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->connectTimeout(5)->timeout(30)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => config('services.openai.model'),
                'messages' => [
                    ['role' => 'system', 'content' => 'Anda adalah asisten belajar TemanUT. Jawab dengan jelas dan akui ketidakpastian.'],
                    ['role' => 'user', 'content' => $text],
                ],
                'max_completion_tokens' => max(1, (int) config('services.openai.max_output_tokens')),
                'store' => false,
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('AI provider unavailable.');
        }
        $content = $response->json('choices.0.message.content');
        $model = $response->json('model');
        $inputTokens = $response->json('usage.prompt_tokens');
        $outputTokens = $response->json('usage.completion_tokens');
        if (! is_string($content) || trim($content) === '' || mb_strlen($content) > 10000 || ! is_string($model)
            || ! is_int($inputTokens) || ! is_int($outputTokens) || $inputTokens < 0 || $outputTokens < 0) {
            throw new RuntimeException('AI provider returned an invalid response.');
        }
        $this->ensureSafe($key, $content);

        return ['text' => $content, 'model' => $model, 'input_tokens' => $inputTokens, 'output_tokens' => $outputTokens];
    }

    private function ensureSafe(string $key, string $text): void
    {
        $response = Http::withToken($key)->connectTimeout(5)->timeout(10)
            ->post('https://api.openai.com/v1/moderations', [
                'model' => 'omni-moderation-latest',
                'input' => $text,
            ]);
        if (! $response->successful() || $response->json('results.0.flagged') !== false) {
            throw new RuntimeException('AI safety check failed.');
        }
    }
}
