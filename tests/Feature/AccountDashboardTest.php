<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\AccountBalancesOverview;
use App\Filament\Widgets\AccountBalancesTable;
use App\Filament\Widgets\CreditCardBillsChart;
use App\Filament\Widgets\CreditCardExpensesTable;
use App\Filament\Widgets\InvestmentsByAccountTable;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Investment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
}
