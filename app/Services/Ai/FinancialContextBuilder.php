<?php

namespace App\Services\Ai;

use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryRule;
use App\Models\CreditCard;
use App\Models\Investment;
use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Reports\MonthlyReportService;
use Carbon\Carbon;

class FinancialContextBuilder
{
    public function __construct(private MonthlyReportService $reportService) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, Carbon $targetMonth, int $historyMonths = 3): array
    {
        $historyMonths = max(1, min(12, $historyMonths));
        $targetStart = $targetMonth->copy()->startOfMonth();
        $windowStart = $targetStart->copy()->subMonthsNoOverflow($historyMonths)->startOfMonth();
        $windowEnd = $targetStart->copy()->subMonthNoOverflow()->endOfMonth();

        $months = [];
        $currentMonthKey = now()->format('Y-m');

        $categoryAgg = [];
        $sumIncome = 0.0;
        $sumExpense = 0.0;
        $sumNet = 0.0;
        $sumInvestIn = 0.0;
        $sumBills = 0.0;

        for ($i = $historyMonths; $i >= 1; $i--) {
            $m = $targetStart->copy()->subMonthsNoOverflow($i);
            $report = $this->reportService->build($user, $m);
            $monthKey = $m->format('Y-m');
            $isPartial = $monthKey === $currentMonthKey;
            $daysElapsed = $isPartial ? now()->day : $m->daysInMonth;

            $income = (float) $report['cashflow']['income'];
            $expense = (float) $report['cashflow']['expense'];
            $net = (float) $report['cashflow']['net_balance'];
            $investIn = (float) $report['investments']['inflows'];
            $investOut = (float) $report['investments']['outflows'];
            $investNet = (float) $report['investments']['net_balance'];
            $billsTotal = (float) $report['credit_cards']['total_current'];

            $sumIncome += $income;
            $sumExpense += $expense;
            $sumNet += $net;
            $sumInvestIn += $investIn;
            $sumBills += $billsTotal;

            $months[] = [
                'month' => $monthKey,
                'label' => $report['meta']['month_label'],
                'is_partial' => $isPartial,
                'days_elapsed' => $daysElapsed,
                'days_in_month' => $m->daysInMonth,
                'income' => round($income, 2),
                'expense' => round($expense, 2),
                'net_balance' => round($net, 2),
                'investments_in' => round($investIn, 2),
                'investments_out' => round($investOut, 2),
                'investments_net' => round($investNet, 2),
                'credit_card_bills_total' => round($billsTotal, 2),
            ];

            foreach ($report['categories']['items'] as $item) {
                $label = (string) $item['label'];

                if (! isset($categoryAgg[$label])) {
                    $categoryAgg[$label] = [
                        'category' => $label,
                        'total_period' => 0.0,
                        'transaction_count' => 0,
                        'by_month' => [],
                    ];
                }

                $categoryAgg[$label]['total_period'] += (float) $item['total'];
                $categoryAgg[$label]['transaction_count'] += (int) $item['count'];
                $categoryAgg[$label]['by_month'][$report['meta']['month_label']] = round((float) $item['total'], 2);
            }
        }

        $categoriesSummary = [];
        foreach ($categoryAgg as $data) {
            $totalPeriod = round($data['total_period'], 2);
            $categoriesSummary[] = [
                'category' => $data['category'],
                'total_period' => $totalPeriod,
                'monthly_average' => round($totalPeriod / $historyMonths, 2),
                'share_of_expenses_pct' => $sumExpense > 0 ? round(($totalPeriod / $sumExpense) * 100, 1) : 0.0,
                'transaction_count' => $data['transaction_count'],
                'by_month' => $data['by_month'],
            ];
        }

        usort($categoriesSummary, fn (array $a, array $b): int => $b['total_period'] <=> $a['total_period']);

        return [
            'target_month' => $targetStart->format('Y-m'),
            'target_month_label' => $this->reportService->monthLabel($targetStart),
            'history_months' => $historyMonths,
            'window' => [
                'start' => $windowStart->toDateString(),
                'end' => $windowEnd->toDateString(),
            ],
            'months' => $months,
            'averages' => [
                'income' => round($sumIncome / $historyMonths, 2),
                'expense' => round($sumExpense / $historyMonths, 2),
                'net_balance' => round($sumNet / $historyMonths, 2),
                'investments_in' => round($sumInvestIn / $historyMonths, 2),
                'credit_card_bills_total' => round($sumBills / $historyMonths, 2),
            ],
            'categories_summary' => $categoriesSummary,
            'top_establishments' => $this->buildTopEstablishments($user, $windowStart, $windowEnd),
            'current_position' => $this->buildCurrentPosition($user),
            'target_month_plan' => $this->buildTargetMonthPlan($user, $targetStart->format('Y-m')),
        ];
    }

    /**
     * @return array<int, array{establishment: string, category: string, total_period: float, count: int, average_ticket: float}>
     */
    private function buildTopEstablishments(User $user, Carbon $windowStart, Carbon $windowEnd): array
    {
        $transactions = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$windowStart, $windowEnd])
            ->get(['transaction_type', 'direction', 'operation_type', 'description', 'merchant_name', 'merchant_category', 'category_slug', 'amount']);

        $groups = [];

        foreach ($transactions as $tx) {
            if ($this->reportService->classifyTransaction($tx) !== 'expense') {
                continue;
            }

            $establishment = CategoryRule::extractEstablishment($tx->description, $tx->merchant_name);
            if ($establishment === '') {
                $establishment = 'Sem identificação';
            }

            $key = CategoryRule::normalizeDescription($establishment) ?: 'sem-identificacao';
            $catKey = filled($tx->category_slug) ? $tx->category_slug : $tx->merchant_category;
            $catLabel = filled($catKey) ? Category::translate($catKey) : 'Sem categoria';

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'establishment' => $establishment,
                    'category' => $catLabel,
                    'total_period' => 0.0,
                    'count' => 0,
                ];
            }

            $groups[$key]['total_period'] += abs((float) $tx->amount);
            $groups[$key]['count']++;
        }

        $result = [];

        foreach ($groups as $item) {
            $total = round($item['total_period'], 2);
            $count = $item['count'];

            $result[] = [
                'establishment' => $item['establishment'],
                'category' => $item['category'],
                'total_period' => $total,
                'count' => $count,
                'average_ticket' => $count > 0 ? round($total / $count, 2) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['total_period'] <=> $a['total_period']);

        return array_slice($result, 0, 20);
    }

    /**
     * @return array<string, float>
     */
    private function buildCurrentPosition(User $user): array
    {
        $accountsBalance = (float) Account::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->sum('balance');

        $investmentsBalance = (float) Investment::query()
            ->where('user_id', $user->id)
            ->where('status', 'ACTIVE')
            ->sum('balance');

        $cards = CreditCard::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->get();

        $creditCardDebt = (float) $cards->sum('balance');
        $futureInstallments = (float) $cards->sum(fn (CreditCard $card): float => $card->futureAfterNextClosingTotal());

        return [
            'accounts_balance' => round($accountsBalance, 2),
            'investments_balance' => round($investmentsBalance, 2),
            'credit_card_debt' => round($creditCardDebt, 2),
            'credit_card_future_installments' => round($futureInstallments, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTargetMonthPlan(User $user, string $referenceMonth): array
    {
        $planEntries = MonthlyPlanEntry::query()
            ->where('user_id', $user->id)
            ->where('reference_month', $referenceMonth)
            ->where('is_active', true)
            ->orderBy('type')
            ->orderByDesc('amount')
            ->get();

        if ($planEntries->isNotEmpty()) {
            return [
                'source' => 'monthly_plan',
                'summary' => MonthlyPlanEntry::summaryForMonth($user->id, $referenceMonth, true),
                'entries' => $planEntries->take(40)->map(fn (MonthlyPlanEntry $entry): array => [
                    'name' => $entry->name,
                    'type' => $entry->type,
                    'category' => $entry->category,
                    'amount' => round((float) $entry->amount, 2),
                ])->values()->all(),
            ];
        }

        $recurring = RecurringItem::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('type')
            ->orderByDesc('default_amount')
            ->get();

        if ($recurring->isNotEmpty()) {
            $income = round((float) $recurring->where('type', RecurringItem::TYPE_INCOME)->sum('default_amount'), 2);
            $expense = round((float) $recurring->where('type', RecurringItem::TYPE_EXPENSE)->sum('default_amount'), 2);

            return [
                'source' => 'recurring_items',
                'summary' => [
                    'income' => $income,
                    'expense' => $expense,
                    'balance' => round($income - $expense, 2),
                ],
                'entries' => $recurring->take(40)->map(fn (RecurringItem $item): array => [
                    'name' => $item->name,
                    'type' => $item->type,
                    'category' => $item->category,
                    'amount' => round((float) $item->default_amount, 2),
                ])->values()->all(),
            ];
        }

        return [
            'source' => 'none',
            'summary' => null,
            'entries' => [],
        ];
    }
}
