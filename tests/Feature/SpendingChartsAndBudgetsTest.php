<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyTransactions;
use App\Filament\Widgets\MonthlySpendingByTypeChart;
use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CategoryRule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SpendingChartsAndBudgetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_spending_chart_groups_debit_transactions_by_category_and_excludes_bill_payments(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 250.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-2',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Roupas',
            'amount' => -150.00,
            'merchant_category' => 'Clothing',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-payment',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Pagamento Fatura',
            'amount' => 1000.00,
            'merchant_category' => 'Credit card payment',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-invest-1',
            'transaction_type' => 'investimento',
            'direction' => 'DEBIT',
            'description' => 'Aplicação CDB',
            'amount' => 2000.00,
            'merchant_category' => 'Renda Fixa',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-invest-2',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Aporte Corretora',
            'amount' => 1500.00,
            'merchant_category' => 'Investments',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-transfer',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Transferência entre contas',
            'amount' => 800.00,
            'merchant_category' => 'Transfer - PIX',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-credit',
            'transaction_type' => 'pix',
            'direction' => 'CREDIT',
            'description' => 'Salário',
            'amount' => 5000.00,
            'merchant_category' => 'Salary',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $otherUser->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'm-other',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Outro',
            'amount' => 9999.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $this->actingAs($user);

        $component = Livewire::test(MonthlySpendingByTypeChart::class);
        $method = new \ReflectionMethod(MonthlySpendingByTypeChart::class, 'getData');
        $data = $method->invoke($component->instance());

        $this->assertSame(['Restaurantes', 'Vestuário'], $data['labels']);
        $this->assertSame([250.0, 150.0], $data['datasets'][0]['data']);
    }

    public function test_category_slug_and_custom_title_translation_reflects_in_charts(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $category = Category::ensureForPluggyName('Eating out');
        $this->assertSame('eating-out', $category->slug);
        $this->assertSame('Restaurantes', $category->title);
        $this->assertSame('Restaurantes', Category::translate('Eating out'));

        $category->update(['title' => 'Comer fora']);
        $this->assertSame('Comer fora', Category::translate('Eating out'));

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'cat-t-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Almoço',
            'amount' => 95.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $category->slug,
            'date' => now(),
        ]);

        $this->actingAs($user);

        $component = Livewire::test(MonthlySpendingByTypeChart::class);
        $method = new \ReflectionMethod(MonthlySpendingByTypeChart::class, 'getData');
        $data = $method->invoke($component->instance());

        $this->assertSame(['Comer fora'], $data['labels']);
    }

    public function test_category_budget_computes_spent_remaining_percentage_and_status(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $budget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'b-tx-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Café',
            'amount' => -200.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $this->assertSame(200.0, $budget->spentInMonth());
        $this->assertSame(300.0, $budget->remainingAmount());
        $this->assertSame(40.0, $budget->usagePercentage());
        $this->assertSame('ok', $budget->statusForMonth());

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'b-tx-2',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Jantar',
            'amount' => 225.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $this->assertSame(425.0, $budget->spentInMonth());
        $this->assertSame(75.0, $budget->remainingAmount());
        $this->assertSame(85.0, $budget->usagePercentage());
        $this->assertSame('warning', $budget->statusForMonth());

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'b-tx-3',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Rodízio',
            'amount' => 100.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $this->assertSame(525.0, $budget->spentInMonth());
        $this->assertSame(-25.0, $budget->remainingAmount());
        $this->assertSame(105.0, $budget->usagePercentage());
        $this->assertSame('exceeded', $budget->statusForMonth());
    }

    public function test_categorizing_transaction_saves_rule_and_auto_categorizes_future_and_uncategorized_matching_transactions(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=acc-rule' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-future-match',
                        'accountId' => 'acc-rule',
                        'description' => 'PADARIA PÃO QUENTE',
                        'amount' => 35.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => null,
                        'merchant' => null,
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'acc-rule',
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $tx1 = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'tx-uncat-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Padaria Pão Quente',
            'amount' => 22.00,
            'merchant_category' => null,
            'date' => now()->subDays(2),
        ]);

        $tx2 = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'tx-uncat-2',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'padaria pão quente',
            'amount' => 18.00,
            'merchant_category' => null,
            'date' => now()->subDay(),
        ]);

        $category = Category::ensureForPluggyName('Food and drinks');
        $updated = CategoryRule::upsertAndApply($tx1, $category);

        $this->assertSame(2, $updated);
        $this->assertSame('Food and drinks', $tx1->fresh()->merchant_category);
        $this->assertSame('food-and-drinks', $tx1->fresh()->category_slug);
        $this->assertSame('Food and drinks', $tx2->fresh()->merchant_category);
        $this->assertSame('food-and-drinks', $tx2->fresh()->category_slug);

        app(SyncPluggyTransactions::class)->syncForAccount($account);

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-future-match',
            'merchant_category' => 'Food and drinks',
            'category_slug' => 'food-and-drinks',
        ]);
    }

    public function test_only_one_budget_allowed_per_category_per_user(): void
    {
        $user = User::factory()->create();

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 800.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
    }
}
