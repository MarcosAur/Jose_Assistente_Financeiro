<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyAccounts;
use App\Models\Account;
use App\Models\PluggyItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PluggySyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_item_authenticates_and_upserts_accounts(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-client-id',
            'services.pluggy.client_secret' => 'test-client-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-api-key'], 200),
            'https://api.pluggy.ai/accounts*' => Http::response([
                'results' => [
                    [
                        'id' => 'acc-1',
                        'type' => 'BANK',
                        'subtype' => 'CHECKING_ACCOUNT',
                        'name' => 'Conta Corrente',
                        'balance' => 1234.56,
                        'currencyCode' => 'BRL',
                    ],
                    [
                        'id' => 'acc-2',
                        'type' => 'BANK',
                        'subtype' => 'SAVINGS_ACCOUNT',
                        'name' => 'Poupança',
                        'balance' => 5000.00,
                        'currencyCode' => 'BRL',
                    ],
                    [
                        'id' => 'cc-1',
                        'type' => 'CREDIT',
                        'subtype' => 'CREDIT_CARD',
                        'name' => 'Cartão Nubank',
                        'balance' => 850.25,
                        'currencyCode' => 'BRL',
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $item = PluggyItem::create([
            'user_id' => $user->id,
            'pluggy_item_id' => 'item-123',
            'connector_name' => 'Nubank',
        ]);

        $count = app(SyncPluggyAccounts::class)->syncItem($item);

        $this->assertSame(3, $count);
        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->id,
            'pluggy_account_id' => 'acc-1',
            'name' => 'Conta Corrente',
            'type' => 'checking',
            'balance' => 1234.56,
        ]);
        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->id,
            'pluggy_account_id' => 'acc-2',
            'name' => 'Poupança',
            'type' => 'savings',
            'balance' => 5000.00,
        ]);
        $this->assertDatabaseHas('credit_card', [
            'user_id' => $user->id,
            'pluggy_account_id' => 'cc-1',
            'name' => 'Cartão Nubank',
            'balance' => 850.25,
        ]);
        $this->assertNotNull($item->fresh()->last_synced_at);
    }
}
