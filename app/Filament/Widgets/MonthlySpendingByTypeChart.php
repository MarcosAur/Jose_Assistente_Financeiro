<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Models\Transaction;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class MonthlySpendingByTypeChart extends ChartWidget
{
    protected ?string $heading = 'Gastos do Mês por Categoria';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '280px';

    public ?string $filter = null;

    protected function getFilters(): ?array
    {
        $monthNames = [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];

        $filters = [];
        $current = now()->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $m = $current->copy()->subMonths($i);
            $filters[$m->format('Y-m')] = $monthNames[$m->month].'/'.$m->format('y');
        }

        return $filters;
    }

    protected function getData(): array
    {
        $month = filled($this->filter)
            ? Carbon::createFromFormat('Y-m', $this->filter)->startOfMonth()
            : now()->startOfMonth();

        $transactions = Transaction::query()
            ->where('user_id', auth()->id())
            ->where('direction', 'DEBIT')
            ->where('transaction_type', '!=', 'investimento')
            ->whereBetween('date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->where(fn ($q) => $q->whereNull('merchant_category')->orWhereNotIn('merchant_category', [
                'Credit card payment',
                'Investments',
                'Fixed income',
                'Transfers',
                'Transfer - PIX',
                'Same person transfer',
                'Third party transfers',
            ]))
            ->get(['merchant_category', 'category_slug', 'amount']);

        $totals = [];
        foreach ($transactions as $tx) {
            $key = filled($tx->category_slug) ? $tx->category_slug : ($tx->merchant_category ?: 'Sem categoria');
            $label = $key === 'Sem categoria' ? 'Sem categoria' : Category::translate($key);
            $totals[$label] = ($totals[$label] ?? 0.0) + abs((float) $tx->amount);
        }

        arsort($totals);

        if (count($totals) > 12) {
            $top = array_slice($totals, 0, 12, true);
            $others = array_sum(array_slice($totals, 12, null, true));
            if ($others > 0) {
                $top['Outros'] = ($top['Outros'] ?? 0.0) + $others;
            }
            $totals = $top;
        }

        $palette = [
            '#f59e0b', '#3b82f6', '#10b981', '#ef4444',
            '#8b5cf6', '#ec4899', '#14b8a6', '#f97316',
            '#6366f1', '#84cc16', '#06b6d4', '#e11d48',
            '#64748b',
        ];

        $labels = array_keys($totals);
        $data = array_map(fn (float $v): float => round($v, 2), array_values($totals));
        $colors = [];

        foreach ($labels as $index => $_) {
            $colors[] = $palette[$index % count($palette)];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Gasto no Mês (R$)',
                    'data' => $data,
                    'backgroundColor' => $colors,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
