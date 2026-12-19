<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Widgets;

use App\Filament\Resources\MonthlyPlanEntries\Pages\ListMonthlyPlanEntries;
use App\Models\MonthlyPlanEntry;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MonthlyPlanStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListMonthlyPlanEntries::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $month = method_exists($page, 'getSelectedMonth')
            ? $page->getSelectedMonth()
            : now()->addMonthNoOverflow()->format('Y-m');

        $rawActive = array_key_exists('is_active', $this->tableFilters ?? [])
            ? ($this->tableFilters['is_active']['value'] ?? null)
            : true;

        $isActive = match ($rawActive) {
            true, 1, '1', 'true' => true,
            false, 0, '0', 'false' => false,
            default => null,
        };

        $summary = MonthlyPlanEntry::summaryForMonth((int) auth()->id(), $month, $isActive);
        $monthLabel = MonthlyPlanEntry::monthLabel($month);

        return [
            Stat::make('Entradas', $this->formatBrl($summary['income']))
                ->description($monthLabel)
                ->color('success'),
            Stat::make('Saídas', $this->formatBrl($summary['expense']))
                ->description('Total planejado no mês')
                ->color('danger'),
            Stat::make('Ainda a Pagar', $this->formatBrl($summary['unpaid_expense']))
                ->description('Saídas pendentes')
                ->color($summary['unpaid_expense'] > 0 ? 'warning' : 'success'),
            Stat::make('Saldo Livre', $this->formatBrl($summary['balance']))
                ->description('Quanto posso gastar')
                ->color($summary['balance'] >= 0 ? 'success' : 'danger'),
        ];
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ ' . number_format($amount, 2, ',', '.');
    }
}
