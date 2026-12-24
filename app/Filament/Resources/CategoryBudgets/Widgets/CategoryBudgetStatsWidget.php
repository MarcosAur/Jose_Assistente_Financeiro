<?php

namespace App\Filament\Resources\CategoryBudgets\Widgets;

use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\Widgets\Concerns\ResolvesBudgetTableFilters;
use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\CategoryBudget;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CategoryBudgetStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageTable;
    use ResolvesBudgetTableFilters;

    protected int|string|array $columnSpan = 'full';

    protected function getTablePage(): string
    {
        return ListCategoryBudgets::class;
    }

    protected function getStats(): array
    {
        $billScope = $this->resolveBillScope();
        $creditCardId = $this->resolveCreditCardId();
        $summary = CategoryBudget::summaryForScope((int) auth()->id(), $billScope, $creditCardId);
        $scopeLabel = CategoryBudget::billScopeLabel($billScope);

        $activeCount = $summary['active_budgets_count'];
        $limitDescription = $activeCount > 0
            ? "{$activeCount} ".($activeCount === 1 ? 'cota ativa' : 'cotas ativas')." · {$scopeLabel}"
            : 'Nenhuma cota ativa cadastrada';

        $pctFormatted = number_format($summary['usage_percentage'], 1, ',', '.');
        $alertsCount = count($summary['alerts']);
        $alertSuffix = $alertsCount > 0
            ? " · {$alertsCount} ".($alertsCount === 1 ? 'alerta ativo' : 'alertas ativos')
            : '';

        if ($summary['total_limit'] <= 0) {
            $spentDescription = 'Sem limite definido';
        } else {
            $spentDescription = "{$pctFormatted}% do limite{$alertSuffix}";
        }

        $spentColor = match (true) {
            $summary['usage_percentage'] >= 100 => 'danger',
            $alertsCount > 0 => 'warning',
            default => 'primary',
        };

        $remainingDescription = match (true) {
            $summary['total_limit'] <= 0 => 'Cadastre uma meta para acompanhar',
            $summary['remaining_in_budgets'] >= 0 => 'Disponível dentro das cotas ativas',
            default => 'Excedeu em '.$this->formatBrl(abs($summary['remaining_in_budgets'])),
        };

        $outsideCats = $summary['outside_categories_count'];
        $outsideTxs = $summary['outside_transactions_count'];
        $outsideDescription = $outsideTxs > 0
            ? "{$outsideCats} ".($outsideCats === 1 ? 'categoria' : 'categorias')." sem cota ({$outsideTxs} ".($outsideTxs === 1 ? 'compra' : 'compras').')'
            : 'Nenhum gasto no cartão fora das cotas';

        return [
            Stat::make('Limite Total das Cotas', $this->formatBrl($summary['total_limit']))
                ->description($limitDescription)
                ->color('info'),
            Stat::make('Gasto no Cartão (Nas Cotas)', $this->formatBrl($summary['spent_in_budgets']))
                ->description($spentDescription)
                ->color($spentColor),
            Stat::make('Ainda Posso Gastar', $this->formatBrl($summary['available_in_budgets']))
                ->description($remainingDescription)
                ->color($summary['remaining_in_budgets'] >= 0 ? 'success' : 'danger'),
            Stat::make('Gastos no Cartão Fora das Cotas', $this->formatBrl($summary['spent_outside_budgets']))
                ->description($outsideDescription)
                ->descriptionIcon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color($summary['spent_outside_budgets'] > 0 ? 'warning' : 'success')
                ->url(TransactionResource::getUrl('index', [
                    'filters' => [
                        'transaction_type' => ['value' => 'credito'],
                    ],
                ])),
        ];
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ '.number_format($amount, 2, ',', '.');
    }
}
