<?php

namespace App\Services\Pluggy;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PluggyClient
{
    private const API_KEY_CACHE_KEY = 'pluggy_api_key';

    public function authenticate(bool $forceRefresh = false): string
    {
        if (! $forceRefresh && Cache::has(self::API_KEY_CACHE_KEY)) {
            return Cache::get(self::API_KEY_CACHE_KEY);
        }

        $clientId = config('services.pluggy.client_id');
        $clientSecret = config('services.pluggy.client_secret');

        if (blank($clientId) || blank($clientSecret)) {
            throw new RuntimeException('Credenciais do Pluggy não configuradas.');
        }

        $response = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout(15)
            ->post('/auth', [
                'clientId' => $clientId,
                'clientSecret' => $clientSecret,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Falha ao autenticar no Pluggy: ' . $response->body());
        }

        $apiKey = $response->json('apiKey');

        if (blank($apiKey)) {
            throw new RuntimeException('Resposta de autenticação do Pluggy sem apiKey.');
        }

        Cache::put(self::API_KEY_CACHE_KEY, $apiKey, now()->addMinutes(110));

        return $apiKey;
    }

    public function createConnectToken(?string $clientUserId = null): string
    {
        $payload = array_filter([
            'clientUserId' => $clientUserId,
        ]);

        $response = $this->requestWithAuth(
            fn (PendingRequest $http) => $http->post('/connect_token', $payload)
        );

        if ($response->failed()) {
            throw new RuntimeException('Falha ao gerar connect token: ' . $response->body());
        }

        return (string) $response->json('accessToken');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAccounts(string $itemId): array
    {
        $response = $this->requestWithAuth(
            fn (PendingRequest $http) => $http->get('/accounts', ['itemId' => $itemId])
        );

        if ($response->failed()) {
            throw new RuntimeException('Falha ao buscar contas no Pluggy: ' . $response->body());
        }

        return $response->json('results', []);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInvestments(string $itemId): array
    {
        return $this->paginateByCursor('/v2/investments', ['itemId' => $itemId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTransactions(string $accountId, ?string $dateFrom = null, ?string $createdAtFrom = null): array
    {
        $query = array_filter([
            'accountId' => $accountId,
            'dateFrom' => $dateFrom,
            'createdAtFrom' => $createdAtFrom,
        ], fn ($v) => filled($v));

        return $this->paginateByCursor('/v2/transactions', $query);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInvestmentTransactions(string $investmentId, ?string $dateFrom = null, ?string $createdAtFrom = null): array
    {
        $query = array_filter([
            'dateFrom' => $dateFrom,
            'createdAtFrom' => $createdAtFrom,
        ], fn ($v) => filled($v));

        return $this->paginateByCursor("/v2/investments/{$investmentId}/transactions", $query);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBills(string $accountId, int $pageSize = 500): array
    {
        $all = [];
        $page = 1;
        $maxPages = 50;

        do {
            $response = $this->requestWithAuth(
                fn (PendingRequest $http) => $http->get('/bills', [
                    'accountId' => $accountId,
                    'pageSize' => $pageSize,
                    'page' => $page,
                ])
            );

            if ($response->failed()) {
                throw new RuntimeException('Falha ao buscar faturas no Pluggy: ' . $response->body());
            }

            $results = $response->json('results', []);
            if (is_array($results)) {
                $all = array_merge($all, $results);
            }

            $totalPages = (int) $response->json('totalPages', 1);
            $page++;
        } while ($page <= $totalPages && $page <= $maxPages);

        return $all;
    }

    /**
     * @param  array<string, mixed>  $initialQuery
     * @return array<int, array<string, mixed>>
     */
    private function paginateByCursor(string $path, array $initialQuery = [], int $maxPages = 100): array
    {
        $all = [];
        $next = null;
        $page = 0;

        do {
            $page++;

            $response = $this->requestWithAuth(function (PendingRequest $http) use ($path, $initialQuery, $next) {
                if ($next !== null) {
                    $suffix = str_starts_with($next, '?') ? $next : '?' . $next;

                    return $http->get($path . $suffix);
                }

                return $http->get($path, $initialQuery);
            });

            if ($response->failed()) {
                throw new RuntimeException("Falha ao consultar {$path} no Pluggy: " . $response->body());
            }

            $results = $response->json('results', []);
            if (is_array($results)) {
                $all = array_merge($all, $results);
            }

            $next = $response->json('next');
        } while (filled($next) && $page < $maxPages);

        return $all;
    }

    private function requestWithAuth(callable $callback)
    {
        $response = $callback($this->authorizedHttp($this->authenticate()));

        if ($response->status() === 401) {
            $response = $callback($this->authorizedHttp($this->authenticate(forceRefresh: true)));
        }

        return $response;
    }

    private function authorizedHttp(string $apiKey): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout(15)
            ->withHeaders([
                'X-API-KEY' => $apiKey,
            ]);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.pluggy.base_url', 'https://api.pluggy.ai'), '/');
    }
}
