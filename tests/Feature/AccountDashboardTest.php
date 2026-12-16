<?php

namespace Tests\Feature;

use App\Filament\Widgets\AccountBalancesOverview;
use App\Models\Account;
use App\Models\CreditCard;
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
            ->assertSee('Saldo Total')
            ->assertSee('R$ 4.000,50')
            ->assertSee('Dívidas nos Cartões')
            ->assertSee('R$ 500,00')
            ->assertSee('Conta Nubank')
            ->assertSee('R$ 1.500,50')
            ->assertSee('Poupança Inter')
            ->assertSee('R$ 2.500,00')
            ->assertDontSee('Conta Outro Usuário');
    }
}
