<?php

namespace App\Filament\Resources\SavingsBoxes\Widgets;

use App\Models\SavingsBox;
use Filament\Widgets\ChartWidget;
use Livewire\Attributes\On;

class SavingsBoxDistributionChart extends ChartWidget
{
    protected ?string $heading = 'Saldo por Caixa (Ordem de Prioridade)';

    protected int|string|array $columnSpan = 'full';

    #[On('savings-box-updated')]
    public function refreshSavingsBoxWidget(): void
    {
        $this->updateChartData();
    }

    protected function getData(): array
    {
        $items = SavingsBox::summaryForUser((int) auth()->id())['items'];

        $palette = [
            '#10b981', '#14b8a6', '#06b6d4', '#3b82f6',
            '#6366f1', '#8b5cf6', '#f59e0b', '#f97316',
        ];

        $labels = [];
        $balances = [];
        $balanceColors = [];
        $targets = [];
        $hasTargets = false;

        foreach ($items as $index => $item) {
            $labels[] = "#{$item['priority']} {$item['name']}";
            $balances[] = $item['balance'];
            $balanceColors[] = $palette[$index % count($palette)];

            if ($item['target_amount'] !== null && $item['target_amount'] > 0) {
                $targets[] = $item['target_amount'];
                $hasTargets = true;
            } else {
                $targets[] = 0.0;
            }
        }

        $datasets = [
            [
                'label' => 'Saldo Atual (R$)',
                'data' => $balances,
                'backgroundColor' => $balanceColors,
            ],
        ];

        if ($hasTargets) {
            $datasets[] = [
                'label' => 'Meta (R$)',
                'data' => $targets,
                'backgroundColor' => '#3b82f6',
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
