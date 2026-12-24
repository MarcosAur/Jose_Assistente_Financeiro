<?php

namespace Tests\Feature;

use App\Filament\Resources\SavingsBoxes\Pages\CreateSavingsBox;
use App\Filament\Resources\SavingsBoxes\Pages\ListSavingsBoxes;
use App\Filament\Resources\SavingsBoxes\Widgets\SavingsBoxDistributionChart;
use App\Filament\Resources\SavingsBoxes\Widgets\SavingsBoxStatsWidget;
use App\Models\SavingsBox;
use App\Models\SavingsBoxMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class SavingsBoxesTest extends TestCase
{
    use RefreshDatabase;

    public function test_deposit_withdraw_transfer_and_movement_deletion_keep_balance_in_sync(): void
    {
        $user = User::factory()->create();

        $emergency = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Reserva de Emergência',
            'priority' => 1,
            'balance' => 0,
            'target_amount' => 10000.00,
            'is_active' => true,
        ]);

        $travel = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Viagem',
            'priority' => 2,
            'balance' => 0,
            'target_amount' => 5000.00,
            'is_active' => true,
        ]);

        $depositMovement = $emergency->deposit(2000.00, 'Aporte inicial');
        $this->assertSame(2000.0, (float) $emergency->fresh()->balance);

        $emergency->withdraw(300.00, 'Imprevisto');
        $this->assertSame(1700.0, (float) $emergency->fresh()->balance);

        $emergency->transferTo($travel, 500.00, 'Separar férias');
        $this->assertSame(1200.0, (float) $emergency->fresh()->balance);
        $this->assertSame(500.0, (float) $travel->fresh()->balance);

        $this->assertDatabaseHas('savings_box_movements', [
            'savings_box_id' => $emergency->id,
            'type' => SavingsBoxMovement::TYPE_WITHDRAWAL,
            'amount' => 500.00,
            'description' => 'Transferência para Viagem — Separar férias',
        ]);
        $this->assertDatabaseHas('savings_box_movements', [
            'savings_box_id' => $travel->id,
            'type' => SavingsBoxMovement::TYPE_DEPOSIT,
            'amount' => 500.00,
            'description' => 'Transferência de Reserva de Emergência — Separar férias',
        ]);

        // Excluir depósito inicial deve recalcular automaticamente o saldo
        $depositMovement->delete();
        $this->assertSame(-800.0, (float) $emergency->fresh()->balance);
    }

    public function test_cannot_withdraw_more_than_available_balance(): void
    {
        $user = User::factory()->create();

        $box = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Reserva',
            'priority' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        $otherBox = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Carro',
            'priority' => 2,
            'balance' => 0,
            'is_active' => true,
        ]);

        $box->deposit(400.00);

        $withdrawFailed = false;
        try {
            $box->withdraw(401.00);
        } catch (InvalidArgumentException) {
            $withdrawFailed = true;
        }
        $this->assertTrue($withdrawFailed, 'Deveria bloquear saque acima do saldo.');

        $transferFailed = false;
        try {
            $box->transferTo($otherBox, 500.00);
        } catch (InvalidArgumentException) {
            $transferFailed = true;
        }
        $this->assertTrue($transferFailed, 'Deveria bloquear transferência acima do saldo.');

        $this->assertSame(400.0, (float) $box->fresh()->balance);
        $this->assertSame(0.0, (float) $otherBox->fresh()->balance);
    }

    public function test_creating_savings_box_with_initial_balance_records_initial_deposit_movement(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(CreateSavingsBox::class)
            ->fillForm([
                'name' => 'Reserva de Emergência',
                'priority' => 1,
                'initial_balance' => 1500,
                'target_amount' => 10000,
                'is_active' => true,
                'notes' => 'CDB liquidez diária',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $box = SavingsBox::query()->where('user_id', $user->id)->where('name', 'Reserva de Emergência')->firstOrFail();

        $this->assertSame(1500.0, (float) $box->balance);
        $this->assertDatabaseHas('savings_box_movements', [
            'user_id' => $user->id,
            'savings_box_id' => $box->id,
            'type' => SavingsBoxMovement::TYPE_DEPOSIT,
            'amount' => 1500.00,
            'description' => 'Saldo inicial',
        ]);
    }

    public function test_savings_boxes_page_filters_active_by_default_and_executes_quick_deposit_withdraw_transfer_actions(): void
    {
        $user = User::factory()->create();

        $activeA = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Emergência',
            'priority' => 1,
            'balance' => 0,
            'target_amount' => 5000.00,
            'is_active' => true,
        ]);

        $activeB = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Viagem',
            'priority' => 2,
            'balance' => 0,
            'target_amount' => 2000.00,
            'is_active' => true,
        ]);

        $inactive = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Caixa Antiga',
            'priority' => 3,
            'balance' => 0,
            'is_active' => false,
        ]);

        $component = Livewire::actingAs($user)
            ->test(ListSavingsBoxes::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$activeA, $activeB])
            ->assertCanNotSeeTableRecords([$inactive])
            ->assertSeeLivewire(SavingsBoxStatsWidget::class)
            ->assertSeeLivewire(SavingsBoxDistributionChart::class)
            ->callTableAction('deposit', $activeA, data: [
                'amount' => 1000,
                'occurred_at' => now()->toDateString(),
                'description' => 'Salário',
            ])
            ->assertNotified('Depósito registrado');

        $this->assertSame(1000.0, (float) $activeA->fresh()->balance);

        // Tentativa de saque acima do saldo deve falhar na validação
        $component->callTableAction('withdraw', $activeA, data: [
            'amount' => 1500,
            'occurred_at' => now()->toDateString(),
        ])->assertHasTableActionErrors(['amount']);

        // Saque válido em nova chamada limpa da página
        $component = Livewire::actingAs($user)
            ->test(ListSavingsBoxes::class)
            ->callTableAction('withdraw', $activeA, data: [
                'amount' => 250,
                'occurred_at' => now()->toDateString(),
                'description' => 'Conserto',
            ])->assertNotified('Saque registrado');

        $this->assertSame(750.0, (float) $activeA->fresh()->balance);

        // Transferência rápida
        $component->callTableAction('transfer', $activeA, data: [
            'destination_id' => $activeB->id,
            'amount' => 300,
            'occurred_at' => now()->toDateString(),
            'description' => 'Planejamento',
        ])->assertNotified('Transferência realizada');

        $this->assertSame(450.0, (float) $activeA->fresh()->balance);
        $this->assertSame(300.0, (float) $activeB->fresh()->balance);

        // Alternância do filtro de ativas / inativas / todas
        $component
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$inactive])
            ->assertCanNotSeeTableRecords([$activeA, $activeB])
            ->removeTableFilter('is_active')
            ->assertCanSeeTableRecords([$activeA, $activeB, $inactive]);
    }

    public function test_savings_box_stats_widget_and_distribution_chart_render_accurate_data(): void
    {
        $user = User::factory()->create();

        $box1 = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Emergência',
            'priority' => 1,
            'balance' => 0,
            'target_amount' => 5000.00,
            'is_active' => true,
        ]);

        $box2 = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Troca de Carro',
            'priority' => 2,
            'balance' => 0,
            'is_active' => true,
        ]);

        $box1->deposit(1200.00, 'Aporte', now()->toDateString());
        $box1->withdraw(200.00, 'Resgate', now()->toDateString());
        $box2->deposit(800.00, 'Aporte mês passado', now()->subMonth()->toDateString());

        Livewire::actingAs($user)
            ->test(SavingsBoxStatsWidget::class)
            ->assertOk()
            ->assertSee('Total nas Caixas')
            ->assertSee('R$ 1.800,00')
            ->assertSee('Depositado no Mês')
            ->assertSee('R$ 1.200,00')
            ->assertSee('Sacado no Mês')
            ->assertSee('R$ 200,00')
            ->assertSee('Balanço do Mês')
            ->assertSee('R$ 1.000,00');

        $chart = Livewire::actingAs($user)->test(SavingsBoxDistributionChart::class);
        $method = new ReflectionMethod(SavingsBoxDistributionChart::class, 'getData');
        $data = $method->invoke($chart->instance());

        $this->assertSame(['#1 Emergência', '#2 Troca de Carro'], $data['labels']);
        $this->assertSame('Saldo Atual (R$)', $data['datasets'][0]['label']);
        $this->assertSame([1000.0, 800.0], $data['datasets'][0]['data']);
        $this->assertSame('Meta (R$)', $data['datasets'][1]['label']);
        $this->assertSame([5000.0, 0.0], $data['datasets'][1]['data']);
    }

    public function test_savings_boxes_are_isolated_per_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownBox = SavingsBox::create([
            'user_id' => $user->id,
            'name' => 'Minha Caixa',
            'priority' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        $otherBox = SavingsBox::create([
            'user_id' => $otherUser->id,
            'name' => 'Caixa de Outro Usuário',
            'priority' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(ListSavingsBoxes::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$ownBox])
            ->assertCanNotSeeTableRecords([$otherBox]);
    }
}
