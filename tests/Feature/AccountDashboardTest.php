<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\AccountBalancesOverview;
use App\Filament\Widgets\AccountBalancesTable;
use App\Filament\Widgets\CreditCardBillsChart;
use App\Filament\Widgets\CreditCardExpensesTable;
use App\Filament\Widgets\InvestmentsByAccountTable;
use App\Filament\Widgets\MonthlySpendingByTypeChart;
use App\Filament\Widgets\SavingsAndInvestmentsTrendChart;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Investment;
use App\Models\SavingsBox;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class AccountDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_filament_login(): void
    {
        $this->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_dashboard_widget_displays_total_and_per_account_balances_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Nubank',
            'institution' => 'Nubank',
            'type' => 'checking',
            'balance' => 1500.50,
            'is_active' => true,
        ]);

        Account::create([
            'user_id' => $user->id,
            'name' => 'Poupança Inter',
            'institution' => 'Inter',
            'type' => 'savings',
            'balance' => 2500.00,
            'is_active' => true,
        ]);

        Account::create([
            'user_id' => $otherUser->id,
            'name' => 'Conta Outro Usuário',
            'institution' => 'Itaú',
            'type' => 'checking',
            'balance' => 9999.00,
            'is_active' => true,
        ]);

        CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Nubank',
            'institution' => 'Nubank',
            'balance' => 300.25,
            'is_active' => true,
        ]);

        CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Inter',
            'institution' => 'Inter',
            'balance' => 199.75,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountBalancesOverview::class)
            ->assertSee('Total nas Contas')
            ->assertSee('R$ 4.000,50')
            ->assertSee('Total Investido')
            ->assertSee('Total em Dívida no Cartão')
            ->assertSee('R$ 500,00')
            ->assertSee('Dívidas Próximas Parcelas')
            ->assertDontSee('Conta Nubank')
            ->assertDontSee('Poupança Inter')
            ->assertDontSee('Conta Outro Usuário');
    }

    public function test_investments_by_account_table_widget_and_dashboard_title(): void
    {
        $user = User::factory()->create();

        $nubank = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Nubank',
            'institution' => 'Nubank',
            'type' => 'checking',
            'balance' => 100.00,
            'is_active' => true,
        ]);

        $neon = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Neon',
            'institution' => 'Neon',
            'type' => 'checking',
            'balance' => 50.00,
            'is_active' => true,
        ]);

        Investment::create([
            'user_id' => $user->id,
            'account_id' => $nubank->id,
            'pluggy_investment_id' => 'inv-1',
            'name' => 'CDB Nubank 1',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 1000.00,
            'amount_original' => 900.00,
            'amount_profit' => 100.00,
        ]);

        Investment::create([
            'user_id' => $user->id,
            'account_id' => $nubank->id,
            'pluggy_investment_id' => 'inv-2',
            'name' => 'CDB Nubank 2',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 500.50,
            'amount_original' => 500.00,
            'amount_profit' => 0.50,
        ]);

        Investment::create([
            'user_id' => $user->id,
            'account_id' => $neon->id,
            'pluggy_investment_id' => 'inv-3',
            'name' => 'CDB Neon',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 250.25,
            'amount_original' => 200.00,
            'amount_profit' => 50.25,
        ]);

        $this->assertSame('Dashboards', Dashboard::getNavigationLabel());

        Livewire::actingAs($user)
            ->test(InvestmentsByAccountTable::class)
            ->assertOk()
            ->assertSee('Conta Nubank')
            ->assertSee('Conta Neon')
            ->assertSee('1.500,50')
            ->assertSee('250,25')
            ->assertSee('1.750,75');
    }

    public function test_account_balances_and_credit_card_expenses_tables(): void
    {
        $user = User::factory()->create();

        Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Nubank',
            'institution' => 'Nubank',
            'type' => 'checking',
            'balance' => 1500.50,
            'is_active' => true,
        ]);

        Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Neon',
            'institution' => 'Neon',
            'type' => 'checking',
            'balance' => 250.25,
            'is_active' => true,
        ]);

        CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Nubank',
            'institution' => 'Nubank',
            'closing_day' => 3,
            'balance' => 1200.00,
            'is_active' => true,
        ]);

        CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Neon',
            'institution' => 'Neon',
            'closing_day' => 7,
            'balance' => 300.50,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(AccountBalancesTable::class)
            ->assertOk()
            ->assertSee('Conta Nubank')
            ->assertSee('Conta Neon')
            ->assertSee('1.500,50')
            ->assertSee('250,25')
            ->assertSee('1.750,75');

        Livewire::actingAs($user)
            ->test(CreditCardExpensesTable::class)
            ->assertOk()
            ->assertSee('Cartão Nubank')
            ->assertSee('Cartão Neon')
            ->assertSee('1.200,00')
            ->assertSee('300,50')
            ->assertSee('1.500,50');
    }

    public function test_dashboard_renders_bills_and_trend_charts_without_monthly_spending_chart(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSee('openSection')
            ->assertSeeLivewire(AccountBalancesTable::class)
            ->assertSeeLivewire(CreditCardExpensesTable::class)
            ->assertSeeLivewire(InvestmentsByAccountTable::class)
            ->assertSeeLivewire(CreditCardBillsChart::class)
            ->assertSeeLivewire(SavingsAndInvestmentsTrendChart::class)
            ->assertDontSeeLivewire(MonthlySpendingByTypeChart::class);
    }

    public function test_savings_and_investments_trend_chart_calculates_cumulative_evolution_dynamically(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Principal',
            'balance' => 1000.00,
        ]);
        $investment = Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-trend-1',
            'name' => 'CDB Teste',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 1600.00,
        ]);

        // Investimento resgatado não deve entrar no saldo total investido
        Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-trend-redeemed',
            'name' => 'CDB Resgatado',
            'type' => 'FIXED_INCOME',
            'status' => 'TOTAL_WITHDRAWAL',
            'balance' => 999.00,
        ]);

        // Duas caixinhas ativas + uma inativa
        $reserveBox = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Reserva',
            'priority' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);
        $carBox = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Carro',
            'priority' => 2,
            'balance' => 0,
            'is_active' => true,
        ]);
        $inactiveBox = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Antiga',
            'priority' => 3,
            'balance' => 0,
            'is_active' => false,
        ]);

        $m0 = now()->startOfMonth();
        $m1 = $m0->copy()->subMonthNoOverflow();
        $m2 = $m0->copy()->subMonthsNoOverflow(2);
        $beforeWindow = $m0->copy()->subMonthsNoOverflow(12);

        $reserveBox->deposit(400.00, 'Saldo anterior', $beforeWindow->toDateString());
        $reserveBox->deposit(200.00, 'Aporte m2', $m2->copy()->day(10)->toDateString());
        $reserveBox->withdraw(100.00, 'Saque m1', $m1->copy()->day(12)->toDateString());
        $reserveBox->deposit(300.00, 'Aporte m0', $m0->copy()->day(5)->toDateString());

        $carBox->deposit(500.00, 'Aporte carro m2', $m2->copy()->day(15)->toDateString());
        $carBox->deposit(250.00, 'Aporte carro m0', $m0->copy()->day(10)->toDateString());

        $inactiveBox->deposit(999.00, 'Ignorar inativa', $m0->copy()->day(10)->toDateString());

        // Mês atual: movimento conta (+500) + API BUY (+500) => não deve duplicar (atual = 1600, m1 = 1100)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'tr-inv-m0-acc',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Aplicação RDB',
            'amount' => -500.00,
            'merchant_category' => 'Investments',
            'category_slug' => 'investments',
            'date' => $m0->copy()->day(10),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'pluggy_transaction_id' => 'tr-inv-m0-api',
            'transaction_type' => 'investimento',
            'direction' => 'CREDIT',
            'operation_type' => 'BUY',
            'description' => 'BUY CDB',
            'amount' => 500.00,
            'date' => $m0->copy()->day(10)->addHours(2),
        ]);

        // Mês -1: resgate conta (-200 -> m2 = 1300)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'tr-inv-m1-acc',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Resgate RDB',
            'amount' => 200.00,
            'merchant_category' => 'Investments',
            'category_slug' => 'investments',
            'date' => $m1->copy()->day(15),
        ]);

        // Mês -2: apenas API BUY (+300 -> m3 = 1000)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'pluggy_transaction_id' => 'tr-inv-m2-api',
            'transaction_type' => 'investimento',
            'direction' => 'CREDIT',
            'operation_type' => 'BUY',
            'description' => 'BUY CDB m2',
            'amount' => 300.00,
            'date' => $m2->copy()->day(20),
        ]);

        $component = Livewire::actingAs($user)
            ->test(SavingsAndInvestmentsTrendChart::class);

        $typeMethod = new ReflectionMethod(SavingsAndInvestmentsTrendChart::class, 'getType');
        $this->assertSame('line', $typeMethod->invoke($component->instance()));

        $dataMethod = new ReflectionMethod(SavingsAndInvestmentsTrendChart::class, 'getData');
        $data = $dataMethod->invoke($component->instance());

        $this->assertCount(12, $data['labels']);
        $this->assertCount(3, $data['datasets']);

        $this->assertSame('Reserva (R$)', $data['datasets'][0]['label']);
        $this->assertFalse($data['datasets'][0]['fill']);
        $this->assertSame(600.0, $data['datasets'][0]['data'][9]);
        $this->assertSame(500.0, $data['datasets'][0]['data'][10]);
        $this->assertSame(800.0, $data['datasets'][0]['data'][11]);

        $this->assertSame('Carro (R$)', $data['datasets'][1]['label']);
        $this->assertFalse($data['datasets'][1]['fill']);
        $this->assertSame(500.0, $data['datasets'][1]['data'][9]);
        $this->assertSame(500.0, $data['datasets'][1]['data'][10]);
        $this->assertSame(750.0, $data['datasets'][1]['data'][11]);

        $this->assertSame('Investimentos Totais (R$)', $data['datasets'][2]['label']);
        $this->assertFalse($data['datasets'][2]['fill']);
        $this->assertSame(1000.0, $data['datasets'][2]['data'][8]);
        $this->assertSame(1300.0, $data['datasets'][2]['data'][9]);
        $this->assertSame(1100.0, $data['datasets'][2]['data'][10]);
        $this->assertSame(1600.0, $data['datasets'][2]['data'][11]);
    }

    public function test_credit_card_bills_chart_defaults_to_platinum_card_when_available(): void
    {
        $user = User::factory()->create();

        $neon = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'NEON STANDARD',
            'institution' => 'Neon',
            'balance' => 300.00,
            'is_active' => true,
        ]);

        $platinum = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'platinum',
            'institution' => 'Nubank',
            'balance' => 1200.00,
            'is_active' => true,
        ]);

        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $neon->id,
            'pluggy_bill_id' => 'bill-neon-def',
            'due_date' => now()->startOfMonth()->toDateString(),
            'total_amount' => 300.00,
            'status' => 'open',
        ]);

        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $platinum->id,
            'pluggy_bill_id' => 'bill-plat-def',
            'due_date' => now()->startOfMonth()->toDateString(),
            'total_amount' => 1200.00,
            'status' => 'open',
        ]);

        $component = Livewire::actingAs($user)
            ->test(CreditCardBillsChart::class);

        $this->assertSame((string) $platinum->id, $component->get('filter'));

        $dataMethod = new ReflectionMethod(CreditCardBillsChart::class, 'getData');
        $data = $dataMethod->invoke($component->instance());

        $this->assertCount(1, $data['datasets']);
        $this->assertSame('platinum', $data['datasets'][0]['label']);
        $this->assertSame(1200.0, $data['datasets'][0]['data'][11]);
    }
}
