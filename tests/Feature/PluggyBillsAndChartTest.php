<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyBills;
use App\Actions\SyncPluggyTransactions;
use App\Filament\Widgets\CreditCardBillsChart;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PluggyBillsAndChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_syncs_bills_with_pagination_and_links_credit_card_transactions_with_merchant_category(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/bills?accountId=cc-1&pageSize=500&page=1' => Http::response([
                'totalPages' => 2,
                'results' => [
                    [
                        'id' => 'bill-closed',
                        'dueDate' => now()->subMonth()->toIso8601String(),
                        'billClosingDate' => now()->subMonth()->subDays(7)->toIso8601String(),
                        'totalAmount' => 1250.35,
                        'totalAmountCurrencyCode' => 'BRL',
                        'minimumPaymentAmount' => 187.55,
                        'allowsInstallments' => true,
                        'financeCharges' => [],
                        'payments' => [
                            ['id' => 'pay-1', 'amount' => 1250.35],
                        ],
                    ],
                ],
            ], 200),
            'https://api.pluggy.ai/bills?accountId=cc-1&pageSize=500&page=2' => Http::response([
                'totalPages' => 2,
                'results' => [
                    [
                        'id' => 'bill-open',
                        'dueDate' => now()->addDays(15)->toIso8601String(),
                        'billClosingDate' => now()->addDays(8)->toIso8601String(),
                        'totalAmount' => 890.00,
                        'totalAmountCurrencyCode' => 'BRL',
                        'minimumPaymentAmount' => 130.00,
                        'allowsInstallments' => false,
                        'financeCharges' => [],
                        'payments' => [],
                    ],
                ],
            ], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-1' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-cc-bill-1',
                        'accountId' => 'cc-1',
                        'description' => 'Supermercado Extra',
                        'amount' => 350.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->subDays(2)->toIso8601String(),
                        'category' => 'Food',
                        'merchant' => [
                            'name' => 'Extra Hiper',
                            'category' => 'Supermercados',
                        ],
                        'creditCardMetadata' => [
                            'billId' => 'bill-open',
                            'installmentNumber' => 1,
                            'totalInstallments' => 1,
                        ],
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Principal',
            'balance' => 5000,
        ]);
        $creditCard = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_account_id' => 'cc-1',
            'name' => 'Cartão Nubank',
            'balance' => 890,
        ]);

        $billsCount = app(SyncPluggyBills::class)->syncForUser($user);
        $txCount = app(SyncPluggyTransactions::class)->syncForCreditCard($creditCard);

        $this->assertSame(2, $billsCount);
        $this->assertSame(1, $txCount);

        $this->assertDatabaseHas('credit_card_bills', [
            'pluggy_bill_id' => 'bill-closed',
            'status' => 'closed',
            'total_amount' => 1250.35,
        ]);
        $openBill = CreditCardBill::where('pluggy_bill_id', 'bill-open')->firstOrFail();
        $this->assertSame('open', $openBill->status);

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-cc-bill-1',
            'credit_card_bill_id' => $openBill->id,
            'merchant_name' => 'Extra Hiper',
            'merchant_category' => 'Supermercados',
        ]);

        $this->assertCount(1, $openBill->transactions);
    }

    public function test_dashboard_bar_chart_aggregates_last_12_months_and_filters_by_card(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $card1 = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão A',
            'balance' => 1000,
        ]);
        $card2 = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão B',
            'balance' => 500,
        ]);
        $otherCard = CreditCard::create([
            'user_id' => $otherUser->id,
            'name' => 'Cartão Outro',
            'balance' => 9999,
        ]);

        $currentMonth = now()->startOfMonth()->addDays(10);
        $lastMonth = now()->startOfMonth()->subMonth()->addDays(10);

        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card1->id,
            'pluggy_bill_id' => 'b-1',
            'due_date' => $currentMonth,
            'total_amount' => 1000.00,
            'status' => 'open',
        ]);
        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card2->id,
            'pluggy_bill_id' => 'b-2',
            'due_date' => $currentMonth,
            'total_amount' => 500.00,
            'status' => 'open',
        ]);
        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card1->id,
            'pluggy_bill_id' => 'b-3',
            'due_date' => $lastMonth,
            'total_amount' => 750.00,
            'status' => 'closed',
        ]);
        CreditCardBill::create([
            'user_id' => $otherUser->id,
            'credit_card_id' => $otherCard->id,
            'pluggy_bill_id' => 'b-other',
            'due_date' => $currentMonth,
            'total_amount' => 9999.00,
            'status' => 'open',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(CreditCardBillsChart::class);
        $method = new \ReflectionMethod(CreditCardBillsChart::class, 'getData');
        $cachedData = $method->invoke($component->instance());

        $this->assertCount(12, $cachedData['labels']);
        $this->assertCount(2, $cachedData['datasets']);
        $this->assertSame('Cartão A', $cachedData['datasets'][0]['label']);
        $this->assertSame(1000.0, $cachedData['datasets'][0]['data'][11]);
        $this->assertSame(750.0, $cachedData['datasets'][0]['data'][10]);
        $this->assertSame('Cartão B', $cachedData['datasets'][1]['label']);
        $this->assertSame(500.0, $cachedData['datasets'][1]['data'][11]);
        $this->assertSame(0.0, $cachedData['datasets'][1]['data'][10]);

        $component->set('filter', (string) $card1->id);
        $filteredData = $method->invoke($component->instance());

        $this->assertCount(1, $filteredData['datasets']);
        $this->assertSame('Cartão A', $filteredData['datasets'][0]['label']);
        $this->assertSame(1000.0, $filteredData['datasets'][0]['data'][11]);
        $this->assertSame(750.0, $filteredData['datasets'][0]['data'][10]);
    }

    public function test_creates_current_open_bill_from_credit_card_balance_when_api_returns_only_closed_bills(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/bills?accountId=cc-1&pageSize=500&page=1' => Http::response([
                'totalPages' => 1,
                'results' => [
                    [
                        'id' => 'bill-closed-only',
                        'dueDate' => now()->subMonth()->toIso8601String(),
                        'billClosingDate' => now()->subMonth()->subDays(7)->toIso8601String(),
                        'totalAmount' => 900.00,
                        'totalAmountCurrencyCode' => 'BRL',
                        'payments' => [['id' => 'pay-1', 'amount' => 900.00]],
                    ],
                ],
            ], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-1' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-open-cycle',
                        'accountId' => 'cc-1',
                        'description' => 'Restaurante Atual',
                        'amount' => 120.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->subDays(8)->toIso8601String(),
                        'merchant' => [
                            'name' => 'Restaurante',
                            'category' => 'Alimentação',
                        ],
                        'creditCardMetadata' => [
                            'billId' => null,
                        ],
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $creditCard = CreditCard::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'cc-1',
            'name' => 'Cartão Nubank',
            'balance' => 450.75,
        ]);

        $billsCount = app(SyncPluggyBills::class)->syncForUser($user);

        $openBill = CreditCardBill::where('pluggy_bill_id', 'open-cc-1')->firstOrFail();
        $this->assertSame('open', $openBill->status);
        $this->assertSame('450.75', (string) $openBill->total_amount);

        $txCount = app(SyncPluggyTransactions::class)->syncForCreditCard($creditCard);

        $this->assertSame(2, $billsCount);
        $this->assertSame(1, $txCount);

        $openBill->refresh();
        $this->assertSame('450.75', (string) $openBill->total_amount);
        $this->assertTrue($openBill->due_date->gte(now()->startOfDay()));

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-open-cycle',
            'credit_card_bill_id' => $openBill->id,
        ]);
    }

    public function test_assigns_installment_transactions_by_credit_card_closing_day_cutoff(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-cutoff' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-inst-current',
                        'accountId' => 'cc-cutoff',
                        'description' => 'Loja Parcela 2/6',
                        'amount' => 150.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-05T14:00:00.000Z',
                        'creditCardMetadata' => [
                            'billId' => 'bill-jan-2027',
                            'installmentNumber' => 2,
                            'totalInstallments' => 6,
                        ],
                    ],
                    [
                        'id' => 'tx-inst-next',
                        'accountId' => 'cc-cutoff',
                        'description' => 'Compra Após Corte',
                        'amount' => 200.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-12T10:00:00.000Z',
                        'creditCardMetadata' => [
                            'billId' => 'bill-jan-2027',
                        ],
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $creditCard = CreditCard::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'cc-cutoff',
            'name' => 'Cartão Corte Dia 10',
            'closing_day' => 10,
            'balance' => 350,
        ]);

        $novBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $creditCard->id,
            'pluggy_bill_id' => 'bill-nov-2026',
            'due_date' => '2026-11-17',
            'closing_date' => '2026-11-10',
            'total_amount' => 500,
            'status' => 'closed',
        ]);
        $decBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $creditCard->id,
            'pluggy_bill_id' => 'bill-dec-2026',
            'due_date' => '2026-12-17',
            'closing_date' => '2026-12-10',
            'total_amount' => 150,
            'status' => 'open',
        ]);
        $janBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $creditCard->id,
            'pluggy_bill_id' => 'bill-jan-2027',
            'due_date' => '2027-01-17',
            'closing_date' => '2027-01-10',
            'total_amount' => 200,
            'status' => 'open',
        ]);

        app(SyncPluggyTransactions::class)->syncForCreditCard($creditCard);

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-inst-current',
            'credit_card_bill_id' => $decBill->id,
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-inst-next',
            'credit_card_bill_id' => $janBill->id,
        ]);

        // Update closing_day to 3 and recalculate: 2026-12-05 is now after Dec 3 cutoff -> moves to Jan 2027 bill
        $creditCard->update(['closing_day' => 3]);
        $decBill->update(['closing_date' => '2026-12-03']);
        $janBill->update(['closing_date' => '2027-01-03']);

        $updated = app(SyncPluggyTransactions::class)->recalculateBillAssociations($creditCard->fresh());

        $this->assertSame(1, $updated);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-inst-current',
            'credit_card_bill_id' => $janBill->id,
        ]);
    }

    public function test_open_bill_equals_pluggy_balance_minus_future_transactions_and_ignores_future_bills(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-calc' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-before-closing',
                        'accountId' => 'cc-calc',
                        'description' => 'Mercado Atual',
                        'amount' => 400.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-15T10:00:00.000Z',
                    ],
                    [
                        'id' => 'tx-after-closing-1',
                        'accountId' => 'cc-calc',
                        'description' => 'Parcela 2/3',
                        'amount' => 300.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-25T15:00:00.000Z',
                    ],
                    [
                        'id' => 'tx-after-closing-2',
                        'accountId' => 'cc-calc',
                        'description' => 'Parcela 3/3',
                        'amount' => 250.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => '2027-01-15T15:00:00.000Z',
                    ],
                    [
                        'id' => 'tx-payment',
                        'accountId' => 'cc-calc',
                        'description' => 'Pagamento Fatura Anterior',
                        'amount' => 1200.00,
                        'currencyCode' => 'BRL',
                        'type' => 'CREDIT',
                        'status' => 'POSTED',
                        'date' => '2026-12-26T09:00:00.000Z',
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $creditCard = CreditCard::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'cc-calc',
            'name' => 'Cartão Cálculo',
            'closing_day' => 20,
            'balance' => 1500.00,
        ]);

        $closedBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $creditCard->id,
            'pluggy_bill_id' => 'bill-closed-nov',
            'due_date' => '2026-11-27',
            'closing_date' => '2026-11-20',
            'total_amount' => 1200.00,
            'status' => 'closed',
        ]);

        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $creditCard->id,
            'pluggy_bill_id' => 'open-cc-calc',
            'due_date' => '2026-12-27',
            'closing_date' => '2026-12-20',
            'total_amount' => 1500.00,
            'status' => 'open',
        ]);

        app(SyncPluggyTransactions::class)->syncForCreditCard($creditCard);

        $this->assertSame(0, CreditCardBill::where('status', 'future')->count());
        $this->assertSame('1200.00', (string) $closedBill->fresh()->total_amount);
        $this->assertSame('950.00', (string) $openBill->fresh()->total_amount);
        $this->assertSame(550.0, $creditCard->futureAfterNextClosingTotal());

        $this->actingAs($user);
        Livewire::test(\App\Filament\Widgets\AccountBalancesOverview::class)
            ->assertSee('Após Próximo Fechamento')
            ->assertSee('R$ 550,00');
    }
}
