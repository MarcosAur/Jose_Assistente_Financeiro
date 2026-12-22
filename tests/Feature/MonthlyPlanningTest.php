<?php

namespace Tests\Feature;

use App\Actions\GenerateMonthlyPlan;
use App\Filament\Resources\MonthlyPlanEntries\MonthlyPlanEntryResource;
use App\Filament\Resources\MonthlyPlanEntries\Pages\ListMonthlyPlanEntries;
use App\Filament\Resources\MonthlyPlanEntries\Widgets\MonthlyPlanStatsWidget;
use App\Filament\Resources\RecurringItems\Pages\ListRecurringItems;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_monthly_plan_uses_default_or_previous_month_and_is_idempotent(): void
    {
        $user = User::factory()->create();

        $water = RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Água',
            'category' => 'Casa',
            'default_amount' => 80.00,
            'due_day' => 10,
            'is_active' => true,
        ]);

        $salary = RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_INCOME,
            'name' => 'Salário',
            'default_amount' => 3600.00,
            'due_day' => 5,
            'is_active' => true,
        ]);

        RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Academia',
            'category' => 'Pessoal',
            'default_amount' => 90.00,
            'due_day' => 20,
            'is_active' => false,
        ]);

        // Seed previous month (2026-12) with an adjusted water bill
        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'recurring_item_id' => $water->id,
            'reference_month' => '2026-12',
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Água',
            'category' => 'Casa',
            'due_day' => 10,
            'amount' => 95.50,
            'is_paid' => true,
        ]);

        $generator = app(GenerateMonthlyPlan::class);

        $created = $generator->generate($user, '2027-01', 'previous_month');
        $this->assertSame(2, $created);

        $waterJan = MonthlyPlanEntry::where('user_id', $user->id)
            ->where('reference_month', '2027-01')
            ->where('recurring_item_id', $water->id)
            ->firstOrFail();

        $salaryJan = MonthlyPlanEntry::where('user_id', $user->id)
            ->where('reference_month', '2027-01')
            ->where('recurring_item_id', $salary->id)
            ->firstOrFail();

        $this->assertSame(95.50, (float) $waterJan->amount);
        $this->assertSame(3600.00, (float) $salaryJan->amount);
        $this->assertFalse($waterJan->is_paid);

        // Re-running should not duplicate
        $this->assertSame(0, $generator->generate($user, '2027-01', 'previous_month'));

        // Generating with 'default' source on another month uses default_amount
        $createdFeb = $generator->generate($user, '2027-02', 'default');
        $this->assertSame(2, $createdFeb);

        $waterFeb = MonthlyPlanEntry::where('user_id', $user->id)
            ->where('reference_month', '2027-02')
            ->where('recurring_item_id', $water->id)
            ->firstOrFail();

        $this->assertSame(80.00, (float) $waterFeb->amount);
    }

    public function test_generate_monthly_plan_uses_credit_card_bill_when_linked(): void
    {
        $user = User::factory()->create();

        $card = CreditCard::create([
            'user_id' => $user->id,
            'name' => 'Cartão Nubank',
            'balance' => 1500.00,
            'currency' => 'BRL',
            'is_active' => true,
        ]);

        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'bill-test-1',
            'due_date' => '2027-01-10',
            'total_amount' => 1420.75,
            'currency' => 'BRL',
            'status' => 'open',
        ]);

        $item = RecurringItem::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Cartão Nubank',
            'category' => 'Pessoal',
            'default_amount' => 1000.00,
            'due_day' => 10,
            'is_active' => true,
        ]);

        $created = app(GenerateMonthlyPlan::class)->generate($user, '2027-01', 'default');
        $this->assertSame(1, $created);

        $entry = MonthlyPlanEntry::where('user_id', $user->id)
            ->where('reference_month', '2027-01')
            ->where('recurring_item_id', $item->id)
            ->firstOrFail();

        $this->assertSame(1420.75, (float) $entry->amount);
    }

    public function test_monthly_summary_and_paid_at_hook(): void
    {
        $user = User::factory()->create();

        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => '2027-01',
            'type' => MonthlyPlanEntry::TYPE_INCOME,
            'name' => 'Salário',
            'amount' => 4000.00,
            'is_paid' => true,
        ]);

        $luz = MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => '2027-01',
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Luz',
            'amount' => 250.00,
            'is_paid' => true,
        ]);

        $agua = MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => '2027-01',
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Água',
            'amount' => 100.00,
            'is_paid' => false,
        ]);

        $this->assertNotNull($luz->paid_at);
        $this->assertNull($agua->paid_at);

        $summary = MonthlyPlanEntry::summaryForMonth($user->id, '2027-01');

        $this->assertSame([
            'income' => 4000.0,
            'expense' => 350.0,
            'unpaid_expense' => 100.0,
            'balance' => 3650.0,
        ], $summary);

        $luz->update(['is_paid' => false]);
        $this->assertNull($luz->fresh()->paid_at);
    }

    public function test_import_finance_spreadsheet_command_imports_items_and_history(): void
    {
        $user = User::factory()->create();

        $this->artisan('finance:import-spreadsheet', [
            '--user' => $user->id,
            '--history' => true,
        ])->assertExitCode(0);

        $this->assertGreaterThan(10, RecurringItem::where('user_id', $user->id)->count());
        $this->assertGreaterThan(100, MonthlyPlanEntry::where('user_id', $user->id)->count());

        $summary = MonthlyPlanEntry::summaryForMonth($user->id, '2027-01');
        $this->assertSame(4100.13, $summary['income']);
        $this->assertSame(3786.13, $summary['expense']);
        $this->assertSame(314.0, $summary['balance']);
    }

    public function test_filament_pages_render_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Água',
            'category' => 'Casa',
            'default_amount' => 90.00,
            'due_day' => 10,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(ListRecurringItems::class)
            ->assertOk()
            ->assertSee('Água');

        Livewire::actingAs($user)
            ->test(ListMonthlyPlanEntries::class)
            ->assertOk()
            ->callAction('generateMonth', data: [
                'reference_month' => '2027-01',
                'source' => 'default',
            ])
            ->assertNotified();

        $this->assertDatabaseHas('monthly_plan_entries', [
            'user_id' => $user->id,
            'reference_month' => '2027-01',
            'name' => 'Água',
        ]);

        Livewire::actingAs($user)
            ->test(MonthlyPlanStatsWidget::class)
            ->assertOk();
    }

    public function test_month_navigation_and_past_month_edit_lock(): void
    {
        $user = User::factory()->create();

        $pastMonth = now()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        $currentMonth = now()->startOfMonth()->format('Y-m');
        $nextMonth = now()->startOfMonth()->addMonthNoOverflow()->format('Y-m');

        $pastEntry = MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $pastMonth,
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Água Passada',
            'amount' => 85.00,
            'is_paid' => false,
        ]);

        $currentEntry = MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $currentMonth,
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Água Atual',
            'amount' => 90.00,
            'is_paid' => false,
        ]);

        $nextEntry = MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $nextMonth,
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Água Próxima',
            'amount' => 95.00,
            'is_paid' => false,
        ]);

        $this->assertFalse($pastEntry->isEditable());
        $this->assertTrue($currentEntry->isEditable());
        $this->assertTrue($nextEntry->isEditable());

        $this->assertFalse(MonthlyPlanEntryResource::canDelete($pastEntry));
        $this->assertTrue(MonthlyPlanEntryResource::canDelete($currentEntry));
        $this->assertTrue(MonthlyPlanEntryResource::canDelete($nextEntry));

        Livewire::actingAs($user)
            ->test(ListMonthlyPlanEntries::class)
            ->assertOk()
            ->assertTableActionVisible('edit', $nextEntry)
            ->assertTableActionVisible('delete', $nextEntry)
            ->callAction('previousMonth')
            ->assertTableActionVisible('edit', $currentEntry)
            ->assertTableActionVisible('delete', $currentEntry)
            ->callAction('previousMonth')
            ->assertTableActionHidden('edit', $pastEntry)
            ->assertTableActionHidden('delete', $pastEntry);
    }

    public function test_active_inactive_filter_and_summary_cards(): void
    {
        $user = User::factory()->create();
        $nextMonth = now()->startOfMonth()->addMonthNoOverflow()->format('Y-m');

        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $nextMonth,
            'type' => MonthlyPlanEntry::TYPE_INCOME,
            'name' => 'Salário Ativo',
            'amount' => 3000.00,
            'is_paid' => true,
            'is_active' => true,
        ]);

        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $nextMonth,
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Luz Ativa',
            'amount' => 200.00,
            'is_paid' => false,
            'is_active' => true,
        ]);

        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $nextMonth,
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Academia Inativa',
            'amount' => 150.00,
            'is_paid' => false,
            'is_active' => false,
        ]);

        $activeSummary = MonthlyPlanEntry::summaryForMonth($user->id, $nextMonth, true);
        $this->assertSame(3000.0, $activeSummary['income']);
        $this->assertSame(200.0, $activeSummary['expense']);
        $this->assertSame(2800.0, $activeSummary['balance']);

        $inactiveSummary = MonthlyPlanEntry::summaryForMonth($user->id, $nextMonth, false);
        $this->assertSame(0.0, $inactiveSummary['income']);
        $this->assertSame(150.0, $inactiveSummary['expense']);

        $allSummary = MonthlyPlanEntry::summaryForMonth($user->id, $nextMonth, null);
        $this->assertSame(350.0, $allSummary['expense']);

        Livewire::actingAs($user)
            ->test(ListMonthlyPlanEntries::class)
            ->assertOk()
            ->assertSee('Luz Ativa')
            ->assertDontSee('Academia Inativa')
            ->filterTable('type', MonthlyPlanEntry::TYPE_INCOME)
            ->assertSee('Salário Ativo')
            ->assertDontSee('Luz Ativa')
            ->resetTableFilters()
            ->filterTable('is_active', false)
            ->assertSee('Academia Inativa')
            ->assertDontSee('Luz Ativa');

        Livewire::actingAs($user)
            ->test(MonthlyPlanStatsWidget::class)
            ->assertOk()
            ->assertSee('R$ 3.000,00')
            ->assertSee('R$ 200,00')
            ->assertSee('R$ 2.800,00')
            ->assertDontSee('R$ 350,00')
            ->assertDontSee('R$ 150,00');

        Livewire::actingAs($user)
            ->test(MonthlyPlanStatsWidget::class, [
                'tableFilters' => ['is_active' => ['value' => false]],
            ])
            ->assertOk()
            ->assertSee('R$ 3.000,00')
            ->assertSee('R$ 200,00')
            ->assertSee('R$ 2.800,00')
            ->assertDontSee('R$ 150,00');

        Livewire::actingAs($user)
            ->test(MonthlyPlanStatsWidget::class, [
                'tableFilters' => ['is_active' => ['value' => null]],
            ])
            ->assertOk()
            ->assertSee('R$ 3.000,00')
            ->assertSee('R$ 200,00')
            ->assertSee('R$ 2.800,00')
            ->assertDontSee('R$ 350,00');
    }

    public function test_recurring_items_page_filters_active_items_by_default(): void
    {
        $user = User::factory()->create();

        $activeItem = RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Água Ativa',
            'category' => 'Casa',
            'default_amount' => 90.00,
            'due_day' => 10,
            'is_active' => true,
        ]);

        $inactiveItem = RecurringItem::create([
            'user_id' => $user->id,
            'type' => RecurringItem::TYPE_EXPENSE,
            'name' => 'Academia Inativa',
            'category' => 'Pessoal',
            'default_amount' => 150.00,
            'due_day' => 15,
            'is_active' => false,
        ]);

        Livewire::actingAs($user)
            ->test(ListRecurringItems::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$activeItem])
            ->assertCanNotSeeTableRecords([$inactiveItem])
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$inactiveItem])
            ->assertCanNotSeeTableRecords([$activeItem])
            ->removeTableFilter('is_active')
            ->assertCanSeeTableRecords([$activeItem, $inactiveItem]);
    }
}
