<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetStatsWidget;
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

    public function test_category_budget_summary_computes_total_limit_in_budget_and_outside_budget_spending(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $gasolina = Category::createCustom('Gasolina');

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 300.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 200.00,
            'alert_threshold' => 80,
            'is_active' => false,
        ]);

        // Dentro das cotas
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-1',
            'transaction_type' => 'credito',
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
            'pluggy_transaction_id' => 'bs-2',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre',
            'amount' => -150.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $gasolina->slug,
            'date' => now(),
        ]);

        // Fora das cotas (cota inativa e sem categoria)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-3',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Loja Roupas',
            'amount' => 120.00,
            'merchant_category' => 'Clothing',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-4',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra avulsa',
            'amount' => -80.00,
            'merchant_category' => null,
            'date' => now(),
        ]);

        // Ignoradas
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-sal',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário',
            'amount' => 5000.00,
            'merchant_category' => 'Salary',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-same',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Transferência própria',
            'amount' => -1000.00,
            'merchant_category' => 'Same person transfer',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-cc-pay-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Pagamento',
            'amount' => -900.00,
            'merchant_category' => 'Credit card payment',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-cc-pay-2',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Pagamento de fatura',
            'amount' => -900.00,
            'merchant_category' => 'Transfers',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-inv-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Aplicação RDB',
            'amount' => -500.00,
            'merchant_category' => 'Investments',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-inv-2',
            'transaction_type' => 'investimento',
            'direction' => 'DEBIT',
            'description' => 'SELL CDB',
            'amount' => 400.00,
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-old',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Mês anterior',
            'amount' => 300.00,
            'merchant_category' => 'Eating out',
            'date' => now()->subMonthNoOverflow(),
        ]);
        Transaction::create([
            'user_id' => $otherUser->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bs-other',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Outro usuário',
            'amount' => 999.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $summary = CategoryBudget::summaryForMonth($user->id);

        $this->assertSame(2, $summary['active_budgets_count']);
        $this->assertSame(800.0, $summary['total_limit']);
        $this->assertSame(400.0, $summary['spent_in_budgets']);
        $this->assertSame(400.0, $summary['remaining_in_budgets']);
        $this->assertSame(50.0, $summary['usage_percentage']);
        $this->assertSame(200.0, $summary['spent_outside_budgets']);
        $this->assertSame(2, $summary['outside_transactions_count']);
        $this->assertSame(2, $summary['outside_categories_count']);
        $this->assertSame(600.0, $summary['total_spent']);
    }

    public function test_category_budgets_page_renders_budget_stats_widget(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $gasolina = Category::createCustom('Gasolina');

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 300.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bw-1',
            'transaction_type' => 'credito',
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
            'pluggy_transaction_id' => 'bw-2',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto',
            'amount' => -150.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $gasolina->slug,
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'bw-3',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Loja',
            'amount' => 200.00,
            'merchant_category' => 'Clothing',
            'date' => now(),
        ]);

        $this->actingAs($user);

        $expectedUrl = CategoryResource::getUrl('index', [
            'filters' => [
                'without_budget' => ['isActive' => true],
                'with_spending' => ['isActive' => true],
            ],
        ]);

        Livewire::test(CategoryBudgetStatsWidget::class)
            ->assertSee('Limite Total das Cotas')
            ->assertSee('R$ 800,00')
            ->assertSee('Gastos Dentro das Cotas')
            ->assertSee('R$ 400,00')
            ->assertSee('Outros Gastos (Fora das Cotas)')
            ->assertSee('R$ 200,00')
            ->assertSee('Total Gasto no Mês')
            ->assertSee('R$ 600,00')
            ->assertSee($expectedUrl, escape: true);

        Livewire::test(ListCategoryBudgets::class)
            ->assertSeeLivewire(CategoryBudgetStatsWidget::class);
    }

    public function test_categories_table_without_budget_filter_shows_only_categories_without_active_budget(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $eatingOut = Category::ensureForPluggyName('Eating out');
        $gasolina = Category::createCustom('Gasolina');
        $clothing = Category::ensureForPluggyName('Clothing');
        $pharmacy = Category::ensureForPluggyName('Pharmacy');
        $leisure = Category::ensureForPluggyName('Leisure');

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 300.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 200.00,
            'alert_threshold' => 80,
            'is_active' => false,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'wb-eat',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 150.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'wb-cloth',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Loja',
            'amount' => 120.00,
            'merchant_category' => 'Clothing',
            'category_slug' => $clothing->slug,
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'wb-pharm',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Farmácia',
            'amount' => -85.00,
            'merchant_category' => 'Pharmacy',
            'category_slug' => $pharmacy->slug,
            'date' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(ListCategories::class)
            ->filterTable('without_budget', true)
            ->assertCanSeeTableRecords([$clothing, $pharmacy, $leisure])
            ->assertCanNotSeeTableRecords([$eatingOut, $gasolina]);

        Livewire::test(ListCategories::class)
            ->filterTable('without_budget', true)
            ->filterTable('with_spending', true)
            ->assertCanSeeTableRecords([$clothing, $pharmacy])
            ->assertCanNotSeeTableRecords([$eatingOut, $gasolina, $leisure]);

        $url = CategoryResource::getUrl('index', [
            'filters' => [
                'without_budget' => ['isActive' => true],
                'with_spending' => ['isActive' => true],
            ],
        ]);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $queryParams);

        Livewire::withQueryParams($queryParams)
            ->test(ListCategories::class)
            ->assertCanSeeTableRecords([$clothing, $pharmacy])
            ->assertCanNotSeeTableRecords([$eatingOut, $gasolina, $leisure]);
    }

    public function test_category_budgets_table_filters_active_budgets_by_default(): void
    {
        $user = User::factory()->create();

        $activeBudget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        $inactiveBudget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 300.00,
            'alert_threshold' => 80,
            'is_active' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ListCategoryBudgets::class)
            ->assertCanSeeTableRecords([$activeBudget])
            ->assertCanNotSeeTableRecords([$inactiveBudget])
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$inactiveBudget])
            ->assertCanNotSeeTableRecords([$activeBudget])
            ->filterTable('is_active', null)
            ->assertCanSeeTableRecords([$activeBudget, $inactiveBudget]);
    }
}
