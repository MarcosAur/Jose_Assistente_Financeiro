<?php

namespace App\Filament\Resources\CategoryBudgets\Widgets;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\CategoryBudget;
use App\Services\Reports\MonthlyReportService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CategoryBudgetStatsWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $summary = CategoryBudget::summaryForMonth((int) auth()->id());
        $monthLabel = app(MonthlyReportService::class)->monthLabel(now()->startOfMonth());

        $activeCount = $summary['active_budgets_count'];
        $limitDescription = $activeCount > 0
            ? "Se usar todas as {$activeCount} " . ($activeCount === 1 ? 'cota ativa' : 'cotas ativas') . ' no limite'
            : 'Nenhuma cota ativa cadastrada';

        $pctFormatted = number_format($summary['usage_percentage'], 1, ',', '.');

        if ($summary['total_limit'] <= 0) {
            $inBudgetDescription = 'Sem limite definido';
        } elseif ($summary['remaining_in_budgets'] >= 0) {
            $inBudgetDescription = "{$pctFormatted}% do limite · Restam " . $this->formatBrl($summary['remaining_in_budgets']);
        } else {
            $inBudgetDescription = "{$pctFormatted}% do limite · Excedeu " . $this->formatBrl(abs($summary['remaining_in_budgets']));
        }

        $inBudgetColor = match (true) {
            $summary['usage_percentage'] >= 100 => 'danger',
            $summary['usage_percentage'] >= 80 => 'warning',
            default => 'success',
        };

        $outsideCats = $summary['outside_categories_count'];
        $outsideTxs = $summary['outside_transactions_count'];
        $outsideDescription = $outsideTxs > 0
            ? "{$outsideCats} " . ($outsideCats === 1 ? 'categoria' : 'categorias') . " sem cota ({$outsideTxs} " . ($outsideTxs === 1 ? 'lançamento' : 'lançamentos') . ')'
            : 'Nenhum gasto fora das cotas';

        return [
            Stat::make('Limite Total das Cotas', $this->formatBrl($summary['total_limit']))
                ->description($limitDescription)
                ->color('info'),
            Stat::make('Gastos Dentro das Cotas', $this->formatBrl($summary['spent_in_budgets']))
                ->description($inBudgetDescription)
                ->color($inBudgetColor),
            Stat::make('Outros Gastos (Fora das Cotas)', $this->formatBrl($summary['spent_outside_budgets']))
                ->description($outsideDescription)
                ->descriptionIcon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color($summary['spent_outside_budgets'] > 0 ? 'warning' : 'success')
                ->url(CategoryResource::getUrl('index', [
                    'filters' => [
                        'without_budget' => ['isActive' => true],
                        'with_spending' => ['isActive' => true],
                    ],
                ])),
            Stat::make('Total Gasto no Mês', $this->formatBrl($summary['total_spent']))
                ->description("Dentro + fora das cotas ({$monthLabel})")
                ->color('gray'),
        ];
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ ' . number_format($amount, 2, ',', '.');
    }
}
