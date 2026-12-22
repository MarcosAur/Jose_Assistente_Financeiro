<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenRouterClient
{
    /**
     * @return array{label: ?string, limit: mixed, usage: mixed, is_free_tier: bool}
     */
    public function testConnection(string $apiKey, ?string $baseUrl = null): array
    {
        if (blank($apiKey)) {
            throw new RuntimeException('Informe uma API Key do OpenRouter para testar a conexão.');
        }

        $response = $this->http($apiKey, $baseUrl, 15)->get('/auth/key');

        if ($response->failed()) {
            $detail = $response->json('error.message') ?: $response->body();

            throw new RuntimeException('Falha ao conectar no OpenRouter: '.$detail);
        }

        $data = $response->json('data', []);

        return [
            'label' => $data['label'] ?? null,
            'limit' => $data['limit'] ?? null,
            'usage' => $data['usage'] ?? null,
            'is_free_tier' => (bool) ($data['is_free_tier'] ?? false),
        ];
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{content: string, model: string, prompt_tokens: ?int, completion_tokens: ?int}
     */
    public function chat(
        string $apiKey,
        string $model,
        array $messages,
        ?string $baseUrl = null,
        float $temperature = 0.4,
        int $maxTokens = 2500
    ): array {
        if (blank($apiKey)) {
            throw new RuntimeException('API Key do OpenRouter não configurada.');
        }

        $response = $this->http($apiKey, $baseUrl, 90)->post('/chat/completions', [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ]);

        if ($response->failed()) {
            $detail = $response->json('error.message') ?: $response->body();

            throw new RuntimeException('Erro ao consultar o OpenRouter: '.$detail);
        }

        $content = $response->json('choices.0.message.content');

        if (is_array($content)) {
            $content = collect($content)
                ->map(fn ($part): string => is_array($part) ? (string) ($part['text'] ?? '') : (string) $part)
                ->implode("\n");
        }

        $trimmed = trim((string) $content);

        if ($trimmed === '') {
            throw new RuntimeException('O OpenRouter retornou uma resposta vazia. Tente outro modelo.');
        }

        return [
            'content' => $trimmed,
            'model' => (string) ($response->json('model') ?: $model),
            'prompt_tokens' => is_numeric($response->json('usage.prompt_tokens')) ? (int) $response->json('usage.prompt_tokens') : null,
            'completion_tokens' => is_numeric($response->json('usage.completion_tokens')) ? (int) $response->json('usage.completion_tokens') : null,
        ];
    }

    private function http(string $apiKey, ?string $baseUrl, int $timeout): PendingRequest
    {
        $resolvedBaseUrl = rtrim((string) ($baseUrl ?: config('services.openrouter.base_url', 'https://openrouter.ai/api/v1')), '/');

        return Http::baseUrl($resolvedBaseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'HTTP-Referer' => (string) config('services.openrouter.site_url', config('app.url', 'http://localhost:8000')),
                'X-Title' => (string) config('services.openrouter.app_name', config('app.name', 'JoseAssistente')),
            ]);
    }
}
