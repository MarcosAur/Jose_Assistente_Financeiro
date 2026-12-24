<?php

namespace Tests\Feature;

use App\Actions\CheckCategoryBudgetAlerts;
use App\Filament\Resources\CategoryBudgets\Pages\CreateCategoryBudget;
use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetOverviewChart;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetProgressChart;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetStatsWidget;
use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Transaction;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class CategoryBudgetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_calculation_counts_only_credit_card_expenses_in_selected_bill_scope(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Corrente',
            'balance' => 3000.00,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Nubank',
            'balance' => 500.00,
            'is_active' => true,
        ]);

        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-open-1',
            'due_date' => '2027-01-10',
            'closing_date' => '2027-01-03',
            'total_amount' => 300.00,
            'status' => 'open',
        ]);

        $closedBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-closed-1',
            'due_date' => '2026-12-10',
            'closing_date' => '2026-12-03',
            'total_amount' => 150.00,
            'status' => 'closed',
        ]);

        $eatingOut = Category::ensureForPluggyName('Eating out');

        $budget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        // Gasto na fatura aberta (deve contar)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'cc-open-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 200.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => '2026-12-20',
        ]);

        // Gasto na fatura fechada (não deve contar na aberta, mas deve contar em 2026-12)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => $closedBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'cc-closed-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Jantar Mês Passado',
            'amount' => 150.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => '2026-11-28',
        ]);

        // Parcela futura sem fatura vinculada (não deve contar na fatura aberta)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => null,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'cc-future-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Parcela Futura',
            'amount' => 120.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => '2027-01-20',
        ]);

        // Gasto no PIX na mesma categoria (deve ser ignorado pois não é cartão)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'pix-1',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Lanche PIX',
            'amount' => -90.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => '2026-12-21',
        ]);

        // Estorno no cartão (CREDIT deve ser ignorado)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'cc-refund-1',
            'transaction_type' => 'credito',
            'direction' => 'CREDIT',
            'description' => 'Estorno',
            'amount' => -50.00,
            'merchant_category' => 'Eating out',
            'category_slug' => $eatingOut->slug,
            'date' => '2026-12-21',
        ]);

        $this->assertSame(200.0, $budget->spentInBillScope('open'));
        $this->assertSame(300.0, $budget->remainingAmount('open'));
        $this->assertSame(300.0, $budget->availableAmount('open'));
        $this->assertSame(40.0, $budget->usagePercentage('open'));
        $this->assertSame('ok', $budget->statusForScope('open'));

        $this->assertSame(150.0, $budget->spentInBillScope('2026-12'));
    }

    public function test_budget_alert_toggle_controls_warning_status_and_notifications(): void
    {
        $user = User::factory()->create();
        $card = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão XP',
            'balance' => 1000.00,
            'is_active' => true,
        ]);
        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-alert-1',
            'due_date' => '2027-01-15',
            'total_amount' => 1000.00,
            'status' => 'open',
        ]);

        $withAlert = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        $withoutAlert = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Supermarkets',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => false,
            'alert_threshold' => null,
            'is_active' => true,
        ]);

        // 85% em Eating out (com aviso ligado -> warning)
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'al-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 425.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        // 90% em Supermarkets (com aviso desligado -> ok)
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'al-2',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Mercado',
            'amount' => 450.00,
            'merchant_category' => 'Supermarkets',
            'date' => now(),
        ]);

        $this->assertSame('warning', $withAlert->statusForScope('open'));
        $this->assertSame('ok', $withoutAlert->statusForScope('open'));

        $alerts = app(CheckCategoryBudgetAlerts::class)->triggeredAlerts($user);
        $this->assertCount(1, $alerts);
        $this->assertSame('Eating out', $alerts[0]['category']);
        $this->assertSame('warning', $alerts[0]['status']);

        // Estourar ambas: sem aviso vira 'exceeded', mas só a com aviso dispara notificação
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'al-3',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Mercado 2',
            'amount' => 100.00,
            'merchant_category' => 'Supermarkets',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'al-4',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante 2',
            'amount' => 100.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $this->assertSame('exceeded', $withoutAlert->statusForScope('open'));
        $this->assertSame('exceeded', $withAlert->statusForScope('open'));

        $alertsAfter = app(CheckCategoryBudgetAlerts::class)->triggeredAlerts($user);
        $this->assertCount(1, $alertsAfter);
        $this->assertSame('exceeded', $alertsAfter[0]['status']);

        $sent = app(CheckCategoryBudgetAlerts::class)->sendNotifications($user);
        $this->assertSame(1, $sent);
        Notification::assertNotified('Cota estourada: Restaurantes');
    }

    public function test_summary_for_scope_computes_in_budget_available_and_outside_credit_card_spending(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000.00,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Cartão',
            'balance' => 600.00,
            'is_active' => true,
        ]);
        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-sum-1',
            'due_date' => '2027-01-10',
            'total_amount' => 600.00,
            'status' => 'open',
        ]);

        $gasolina = Category::createCustom('Gasolina');

        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 300.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 400.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => false,
        ]);

        // Gastos no cartão dentro das cotas
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'sum-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 250.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'sum-2',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto',
            'amount' => 150.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $gasolina->slug,
            'date' => now(),
        ]);

        // Gasto no cartão fora das cotas ativas (cota inativa)
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'sum-3',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Loja',
            'amount' => 200.00,
            'merchant_category' => 'Clothing',
            'date' => now(),
        ]);

        // Gasto no débito fora do cartão (não entra na soma)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'sum-deb-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Farmácia',
            'amount' => -95.00,
            'merchant_category' => 'Pharmacy',
            'date' => now(),
        ]);

        $summary = CategoryBudget::summaryForScope($user->id);

        $this->assertSame(2, $summary['active_budgets_count']);
        $this->assertSame(800.0, $summary['total_limit']);
        $this->assertSame(400.0, $summary['spent_in_budgets']);
        $this->assertSame(400.0, $summary['remaining_in_budgets']);
        $this->assertSame(400.0, $summary['available_in_budgets']);
        $this->assertSame(50.0, $summary['usage_percentage']);
        $this->assertSame(200.0, $summary['spent_outside_budgets']);
        $this->assertSame(1, $summary['outside_categories_count']);
        $this->assertSame(600.0, $summary['total_spent']);
    }

    public function test_category_budgets_page_filters_active_by_default_and_renders_widgets_and_alerts(): void
    {
        $user = User::factory()->create();
        $card = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Principal',
            'balance' => 450.00,
            'is_active' => true,
        ]);
        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-page-1',
            'due_date' => '2027-01-10',
            'total_amount' => 450.00,
            'status' => 'open',
        ]);

        $activeBudget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        $inactiveBudget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 300.00,
            'notify_on_threshold' => false,
            'alert_threshold' => null,
            'is_active' => false,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'page-tx-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 425.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(ListCategoryBudgets::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$activeBudget])
            ->assertCanNotSeeTableRecords([$inactiveBudget])
            ->assertSeeLivewire(CategoryBudgetStatsWidget::class)
            ->assertSeeLivewire(CategoryBudgetProgressChart::class)
            ->assertSeeLivewire(CategoryBudgetOverviewChart::class)
            ->assertNotified('Alerta de cota: Restaurantes')
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$inactiveBudget])
            ->assertCanNotSeeTableRecords([$activeBudget])
            ->removeTableFilter('is_active')
            ->assertCanSeeTableRecords([$activeBudget, $inactiveBudget]);

        Livewire::actingAs($user)
            ->test(CategoryBudgetStatsWidget::class)
            ->assertSee('Limite Total das Cotas')
            ->assertSee('R$ 500,00')
            ->assertSee('Gasto no Cartão (Nas Cotas)')
            ->assertSee('R$ 425,00')
            ->assertSee('Ainda Posso Gastar')
            ->assertSee('R$ 75,00');
    }

    public function test_can_create_budget_via_form_with_and_without_alert_threshold(): void
    {
        $user = User::factory()->create();
        Category::ensureForPluggyName('Eating out');
        Category::ensureForPluggyName('Supermarkets');

        Livewire::actingAs($user)
            ->test(CreateCategoryBudget::class)
            ->fillForm([
                'category' => 'Eating out',
                'monthly_limit' => 600,
                'notify_on_threshold' => true,
                'alert_threshold' => 75,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::actingAs($user)
            ->test(CreateCategoryBudget::class)
            ->fillForm([
                'category' => 'Supermarkets',
                'monthly_limit' => 900,
                'notify_on_threshold' => false,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('category_budgets', [
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 600.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 75,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('category_budgets', [
            'user_id' => $user->id,
            'category' => 'Supermarkets',
            'monthly_limit' => 900.00,
            'notify_on_threshold' => false,
            'alert_threshold' => null,
            'is_active' => true,
        ]);
    }

    public function test_charts_show_spent_and_available_by_category(): void
    {
        $user = User::factory()->create();
        $card = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão',
            'balance' => 350.00,
            'is_active' => true,
        ]);
        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-dash-1',
            'due_date' => '2027-01-10',
            'total_amount' => 350.00,
            'status' => 'open',
        ]);

        $combustivel = Category::createCustom('Gasolina');

        $budget = CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'dash-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto',
            'amount' => 350.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $combustivel->slug,
            'date' => now(),
        ]);

        // Verifica sincronização de renomeação de categoria personalizada
        $combustivel->update(['title' => 'Combustível']);
        $this->assertSame('Combustível', $budget->fresh()->category);

        $chartComponent = Livewire::actingAs($user)->test(CategoryBudgetProgressChart::class);
        $method = new ReflectionMethod(CategoryBudgetProgressChart::class, 'getData');
        $barData = $method->invoke($chartComponent->instance());

        $this->assertSame(['Combustível'], $barData['labels']);
        $this->assertSame('Gasto no Cartão (R$)', $barData['datasets'][0]['label']);
        $this->assertSame([350.0], $barData['datasets'][0]['data']);
        $this->assertSame('Ainda Disponível (R$)', $barData['datasets'][1]['label']);
        $this->assertSame([150.0], $barData['datasets'][1]['data']);

        $overviewData = CategoryBudget::buildOverviewChartData($user->id);
        $this->assertSame(['Gasto no Cartão (R$)', 'Disponível para Gastar (R$)'], $overviewData['labels']);
        $this->assertSame([350.0, 150.0], $overviewData['datasets'][0]['data']);
    }

    public function test_imports_open_bill_credit_card_categories_as_zeroed_budgets(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000.00,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Cartão',
            'balance' => 300.00,
            'is_active' => true,
        ]);
        $openBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-imp-open',
            'due_date' => '2027-01-10',
            'total_amount' => 300.00,
            'status' => 'open',
        ]);
        $closedBill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-imp-closed',
            'due_date' => '2026-12-10',
            'total_amount' => 100.00,
            'status' => 'closed',
        ]);

        Category::ensureForPluggyName('Eating out');
        Category::ensureForPluggyName('Clothing');
        Category::ensureForPluggyName('Groceries');

        // Já existe uma meta para Eating out -> não deve duplicar
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
            'notify_on_threshold' => true,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'imp-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante',
            'amount' => 100.00,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $openBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'imp-2',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Loja',
            'amount' => 200.00,
            'merchant_category' => 'Clothing',
            'date' => now(),
        ]);

        // Fatura fechada e PIX não devem ser importados
        Transaction::create([
            'user_id' => $user->id,
            'credit_card_bill_id' => $closedBill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'imp-3',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Mercado Fechado',
            'amount' => 100.00,
            'merchant_category' => 'Groceries',
            'date' => now()->subMonth(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'imp-4',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Mercado PIX',
            'amount' => -50.00,
            'merchant_category' => 'Groceries',
            'date' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(ListCategoryBudgets::class)
            ->callAction('importOpenBillCategories')
            ->assertNotified('Categorias importadas');

        $this->assertDatabaseHas('category_budgets', [
            'user_id' => $user->id,
            'category' => 'Clothing',
            'monthly_limit' => 0.00,
            'is_active' => true,
        ]);

        // Eating out permanece com 500.00 e Groceries não foi importada
        $this->assertDatabaseHas('category_budgets', [
            'user_id' => $user->id,
            'category' => 'Eating out',
            'monthly_limit' => 500.00,
        ]);
        $this->assertDatabaseMissing('category_budgets', [
            'user_id' => $user->id,
            'category' => 'Groceries',
        ]);
    }
}
