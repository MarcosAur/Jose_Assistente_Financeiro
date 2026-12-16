<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyInvestments;
use App\Actions\SyncPluggyTransactions;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Investment;
use App\Models\PluggyItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PluggyInvestmentsAndTransactionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_syncs_investments_with_cursor_pagination_and_links_account_id(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/investments?itemId=item-1' => Http::response([
                'results' => [
                    [
                        'id' => 'inv-1',
                        'itemId' => 'item-1',
                        'type' => 'FIXED_INCOME',
                        'subtype' => 'CDB',
                        'name' => 'CDB 110% CDI',
                        'balance' => 10500.00,
                        'amountOriginal' => 10000.00,
                        'amountProfit' => 500.00,
                        'currencyCode' => 'BRL',
                        'status' => 'ACTIVE',
                        'date' => '2026-12-01T00:00:00.000Z',
                    ],
                ],
                'next' => '?itemId=item-1&after=cursor-page-2',
            ], 200),
            'https://api.pluggy.ai/v2/investments?itemId=item-1&after=cursor-page-2' => Http::response([
                'results' => [
                    [
                        'id' => 'inv-2',
                        'itemId' => 'item-1',
                        'type' => 'EQUITY',
                        'subtype' => 'STOCK',
                        'name' => 'PETR4',
                        'balance' => 3200.50,
                        'currencyCode' => 'BRL',
                        'status' => 'ACTIVE',
                        'date' => '2026-12-01T00:00:00.000Z',
                    ],
                    [
                        'id' => 'inv-resgatado',
                        'itemId' => 'item-1',
                        'type' => 'FIXED_INCOME',
                        'subtype' => 'CDB',
                        'name' => 'CDB Resgatado',
                        'balance' => 0,
                        'currencyCode' => 'BRL',
                        'status' => 'TOTAL_WITHDRAWAL',
                        'date' => '2026-12-01T00:00:00.000Z',
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $item = PluggyItem::create([
            'user_id' => $user->id,
            'pluggy_item_id' => 'item-1',
            'connector_name' => 'XP',
        ]);
        $account = Account::create([
            'user_id' => $user->id,
            'pluggy_item_id' => $item->id,
            'pluggy_account_id' => 'acc-1',
            'name' => 'Conta XP',
            'balance' => 1000,
        ]);

        $count = app(SyncPluggyInvestments::class)->syncItem($item);

        $this->assertSame(2, $count);
        $this->assertDatabaseHas('investments', [
            'pluggy_investment_id' => 'inv-1',
            'account_id' => $account->id,
            'name' => 'CDB 110% CDI',
            'balance' => 10500.00,
        ]);
        $this->assertDatabaseHas('investments', [
            'pluggy_investment_id' => 'inv-2',
            'account_id' => $account->id,
            'name' => 'PETR4',
            'balance' => 3200.50,
        ]);
        $this->assertDatabaseMissing('investments', [
            'pluggy_investment_id' => 'inv-resgatado',
        ]);
    }

    public function test_syncs_polymorphic_transactions_from_account_credit_card_and_investment(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=acc-1' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-pix-1',
                        'accountId' => 'acc-1',
                        'description' => 'Transferência PIX enviada',
                        'amount' => 250.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-10T12:00:00.000Z',
                        'paymentData' => ['paymentMethod' => 'PIX'],
                    ],
                    [
                        'id' => 'tx-deb-1',
                        'accountId' => 'acc-1',
                        'description' => 'Padaria Central',
                        'amount' => 42.50,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-11T09:00:00.000Z',
                    ],
                ],
                'next' => null,
            ], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-1' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-cc-1',
                        'accountId' => 'cc-1',
                        'description' => 'Amazon Marketplace',
                        'amount' => 199.90,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-12T15:00:00.000Z',
                    ],
                ],
                'next' => null,
            ], 200),
            'https://api.pluggy.ai/v2/investments/inv-1/transactions' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-inv-1',
                        'type' => 'BUY',
                        'movementType' => 'CREDIT',
                        'amount' => 1000.00,
                        'quantity' => 10,
                        'value' => 100.00,
                        'date' => '2026-12-13T10:00:00.000Z',
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'acc-1',
            'name' => 'Conta Nubank',
            'balance' => 3000,
        ]);
        $creditCard = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_account_id' => 'cc-1',
            'name' => 'Cartão Nubank',
            'balance' => 500,
        ]);
        $investment = Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-1',
            'name' => 'CDB Nubank',
            'type' => 'FIXED_INCOME',
            'balance' => 1000,
        ]);

        $count = app(SyncPluggyTransactions::class)->syncForUser($user);

        $this->assertSame(4, $count);

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-pix-1',
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'transaction_type' => 'pix',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-deb-1',
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'transaction_type' => 'debito',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-cc-1',
            'account_id' => $account->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $creditCard->id,
            'transaction_type' => 'credito',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-inv-1',
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'transaction_type' => 'investimento',
            'operation_type' => 'BUY',
        ]);

        $this->assertCount(1, $creditCard->transactions);
        $this->assertCount(1, $investment->transactions);
        $this->assertCount(2, $account->transactions);
        $this->assertInstanceOf(CreditCard::class, Transaction::where('pluggy_transaction_id', 'tx-cc-1')->first()->transactionable);
    }
}
