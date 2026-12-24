<?php

namespace App\Filament\Widgets;

use App\Models\CreditCard;
use App\Models\CreditCardBill;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class CreditCardBillsChart extends ChartWidget
{
    protected ?string $heading = 'Faturas dos Últimos 12 Meses';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '280px';

    public ?string $filter = 'all';

    public function mount(): void
    {
        $platinumCardId = CreditCard::query()
            ->where('user_id', auth()->id())
            ->whereRaw('LOWER(name) LIKE ?', ['%platinum%'])
            ->orderBy('id')
            ->value('id');

        $this->filter = $platinumCardId !== null ? (string) $platinumCardId : 'all';

        parent::mount();
    }

    protected function getFilters(): ?array
    {
        $cards = CreditCard::query()
            ->where('user_id', auth()->id())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return ['all' => 'Todos os cartões'] + $cards;
    }

    protected function getData(): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $end = now()->endOfMonth();

        $cards = CreditCard::query()
            ->where('user_id', auth()->id())
            ->when(
                $this->filter && $this->filter !== 'all',
                fn ($query) => $query->where('id', (int) $this->filter)
            )
            ->orderBy('name')
            ->get(['id', 'name']);

        $bills = CreditCardBill::query()
            ->where('user_id', auth()->id())
            ->where('status', '!=', 'future')
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('credit_card_id', $cards->pluck('id'))
            ->get(['credit_card_id', 'due_date', 'total_amount']);

        $totalsByCardAndMonth = [];
        foreach ($bills as $bill) {
            $key = $bill->due_date->format('Y-m');
            $totalsByCardAndMonth[$bill->credit_card_id][$key] = ($totalsByCardAndMonth[$bill->credit_card_id][$key] ?? 0.0)
                + (float) $bill->total_amount;
        }

        $monthNames = [
            1 => 'Jan',
            2 => 'Fev',
            3 => 'Mar',
            4 => 'Abr',
            5 => 'Mai',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Ago',
            9 => 'Set',
            10 => 'Out',
            11 => 'Nov',
            12 => 'Dez',
        ];

        $monthKeys = [];
        $labels = [];

        for ($i = 0; $i < 12; $i++) {
            /** @var Carbon $month */
            $month = $start->copy()->addMonths($i);
            $monthKeys[] = $month->format('Y-m');
            $labels[] = $monthNames[$month->month].'/'.$month->format('y');
        }

        $palette = [
            '#f59e0b',
            '#3b82f6',
            '#10b981',
            '#ef4444',
            '#8b5cf6',
            '#ec4899',
            '#14b8a6',
            '#f97316',
        ];

        $datasets = [];
        foreach ($cards->values() as $index => $card) {
            $cardData = [];
            foreach ($monthKeys as $key) {
                $cardData[] = round($totalsByCardAndMonth[$card->id][$key] ?? 0.0, 2);
            }

            $datasets[] = [
                'label' => $card->name,
                'data' => $cardData,
                'backgroundColor' => $palette[$index % count($palette)],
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
