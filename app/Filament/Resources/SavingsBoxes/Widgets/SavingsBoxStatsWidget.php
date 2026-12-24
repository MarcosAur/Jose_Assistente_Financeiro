<?php

namespace App\Filament\Resources\SavingsBoxes\Widgets;

use App\Models\MonthlyPlanEntry;
use App\Models\SavingsBox;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class SavingsBoxStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    #[On('savings-box-updated')]
    public function refreshSavingsBoxWidget(): void {}

    protected function getStats(): array
    {
        $summary = SavingsBox::summaryForUser((int) auth()->id());
        $activeCount = $summary['active_count'];
        $monthLabel = MonthlyPlanEntry::monthLabel(now()->format('Y-m'));

        $totalDescription = $activeCount > 0
            ? "{$activeCount} ".($activeCount === 1 ? 'caixa ativa' : 'caixas ativas')
            : 'Nenhuma caixa ativa cadastrada';

        return [
            Stat::make('Total nas Caixas', $this->formatBrl($summary['total_balance']))
                ->description($totalDescription)
                ->color('info'),
            Stat::make('Depositado no Mês', $this->formatBrl($summary['month_deposits']))
                ->description($monthLabel)
                ->color('success'),
            Stat::make('Sacado no Mês', $this->formatBrl($summary['month_withdrawals']))
                ->description($monthLabel)
                ->color($summary['month_withdrawals'] > 0 ? 'danger' : 'gray'),
            Stat::make('Balanço do Mês', $this->formatBrl($summary['month_net']))
                ->description('Depósitos menos saques')
                ->color($summary['month_net'] >= 0 ? 'success' : 'danger'),
        ];
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ '.number_format($amount, 2, ',', '.');
    }
}
