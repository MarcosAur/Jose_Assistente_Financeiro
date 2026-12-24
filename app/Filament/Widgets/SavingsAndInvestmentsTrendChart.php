<?php

namespace App\Filament\Widgets;

use App\Models\Investment;
use App\Models\SavingsBox;
use App\Models\SavingsBoxMovement;
use App\Models\Transaction;
use App\Services\Reports\MonthlyReportService;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class SavingsAndInvestmentsTrendChart extends ChartWidget
{
    protected ?string $heading = 'Evolução (Últimos 12 Meses)';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $endMonth = now()->startOfMonth();
        $startMonth = $endMonth->copy()->subMonthsNoOverflow(11);
        $userId = auth()->id();

        $monthNames = [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];

        $monthKeys = [];
        $labels = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $startMonth->copy()->addMonthsNoOverflow($i);
            $monthKeys[] = $month->format('Y-m');
            $labels[] = $monthNames[$month->month].'/'.$month->format('y');
        }

        if ($userId === null) {
            return [
                'datasets' => [],
                'labels' => $labels,
            ];
        }

        $datasets = [
            ...$this->buildSavingsBoxesDatasets((int) $userId, $startMonth, $endMonth, $monthKeys),
            $this->buildInvestmentsDataset((int) $userId, $startMonth, $endMonth, $monthKeys),
        ];

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @param  array<int, string>  $monthKeys
     * @return array<int, array<string, mixed>>
     */
    private function buildSavingsBoxesDatasets(
        int $userId,
        Carbon $startMonth,
        Carbon $endMonth,
        array $monthKeys
    ): array {
        $activeBoxes = SavingsBox::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($activeBoxes->isEmpty()) {
            return [];
        }

        $movementsByBox = SavingsBoxMovement::query()
            ->where('user_id', $userId)
            ->whereIn('savings_box_id', $activeBoxes->pluck('id'))
            ->where('occurred_at', '<=', $endMonth->copy()->endOfMonth()->toDateString())
            ->get(['savings_box_id', 'type', 'amount', 'occurred_at'])
            ->groupBy('savings_box_id');

        $palette = [
            '#10b981', '#f59e0b', '#8b5cf6', '#ec4899',
            '#14b8a6', '#f97316', '#84cc16', '#06b6d4',
        ];

        $startDate = $startMonth->copy()->startOfDay();
        $datasets = [];

        foreach ($activeBoxes->values() as $index => $box) {
            $boxMovements = $movementsByBox->get($box->id, collect());
            $initialBalance = 0.0;
            $monthlyNet = [];

            foreach ($boxMovements as $movement) {
                $signed = $movement->type === SavingsBoxMovement::TYPE_DEPOSIT
                    ? (float) $movement->amount
                    : -((float) $movement->amount);

                $date = Carbon::parse($movement->occurred_at);

                if ($date->lt($startDate)) {
                    $initialBalance += $signed;
                } else {
                    $ym = $date->format('Y-m');
                    $monthlyNet[$ym] = ($monthlyNet[$ym] ?? 0.0) + $signed;
                }
            }

            $running = $initialBalance;
            $data = [];

            foreach ($monthKeys as $ym) {
                $running += $monthlyNet[$ym] ?? 0.0;
                $data[] = max(0.0, round($running, 2));
            }

            $color = $palette[$index % count($palette)];

            $datasets[] = [
                'label' => "{$box->name} (R$)",
                'data' => $data,
                'borderColor' => $color,
                'backgroundColor' => $color,
                'tension' => 0.3,
                'fill' => false,
            ];
        }

        return $datasets;
    }

    /**
     * @param  array<int, string>  $monthKeys
     * @return array<string, mixed>
     */
    private function buildInvestmentsDataset(
        int $userId,
        Carbon $startMonth,
        Carbon $endMonth,
        array $monthKeys
    ): array {
        $currentTotalInvested = round((float) Investment::query()
            ->where('user_id', $userId)
            ->where('status', 'ACTIVE')
            ->sum('balance'), 2);

        $transactions = Transaction::query()
            ->where('user_id', $userId)
            ->whereBetween('date', [
                $startMonth->copy()->startOfDay(),
                $endMonth->copy()->endOfMonth()->endOfDay(),
            ])
            ->where(function (Builder $query): void {
                $query->where('transaction_type', 'investimento')
                    ->orWhereIn('merchant_category', ['Investments', 'Fixed income'])
                    ->orWhereIn('category_slug', ['investments', 'fixed-income']);
            })
            ->get([
                'transaction_type',
                'direction',
                'operation_type',
                'merchant_category',
                'category_slug',
                'description',
                'amount',
                'date',
            ]);

        $reportService = app(MonthlyReportService::class);
        $accountNetByMonth = [];
        $hasAccountByMonth = [];
        $apiNetByMonth = [];
        $allMonths = [];

        foreach ($transactions as $tx) {
            if ($tx->date === null) {
                continue;
            }

            $class = $reportService->classifyTransaction($tx);
            $ym = $tx->date->format('Y-m');
            $amount = abs((float) $tx->amount);

            if ($class === 'investment_in') {
                $accountNetByMonth[$ym] = ($accountNetByMonth[$ym] ?? 0.0) + $amount;
                $hasAccountByMonth[$ym] = true;
                $allMonths[$ym] = true;
            } elseif ($class === 'investment_out') {
                $accountNetByMonth[$ym] = ($accountNetByMonth[$ym] ?? 0.0) - $amount;
                $hasAccountByMonth[$ym] = true;
                $allMonths[$ym] = true;
            } elseif ($class === 'investment_api_in') {
                $apiNetByMonth[$ym] = ($apiNetByMonth[$ym] ?? 0.0) + $amount;
                $allMonths[$ym] = true;
            } elseif ($class === 'investment_api_out') {
                $apiNetByMonth[$ym] = ($apiNetByMonth[$ym] ?? 0.0) - $amount;
                $allMonths[$ym] = true;
            }
        }

        $netByMonth = [];

        foreach (array_keys($allMonths) as $ym) {
            $netByMonth[$ym] = ($hasAccountByMonth[$ym] ?? false)
                ? ($accountNetByMonth[$ym] ?? 0.0)
                : ($apiNetByMonth[$ym] ?? 0.0);
        }

        $balanceByMonth = [];
        $cursor = $endMonth->copy();
        $running = $currentTotalInvested;

        while ($cursor->gte($startMonth)) {
            $ym = $cursor->format('Y-m');
            $balanceByMonth[$ym] = max(0.0, round($running, 2));
            $running -= ($netByMonth[$ym] ?? 0.0);
            $cursor->subMonthNoOverflow();
        }

        $data = array_map(
            fn (string $ym): float => $balanceByMonth[$ym] ?? 0.0,
            $monthKeys
        );

        return [
            'label' => 'Investimentos Totais (R$)',
            'data' => $data,
            'borderColor' => '#3b82f6',
            'backgroundColor' => '#3b82f6',
            'tension' => 0.3,
            'fill' => false,
        ];
    }
}
