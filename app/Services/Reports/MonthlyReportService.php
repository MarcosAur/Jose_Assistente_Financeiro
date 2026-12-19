<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MonthlyReportService
{
    /**
     * @var array<int, string>
     */
    private const INVESTMENT_CATEGORIES = ['Investments', 'Fixed income'];

    /**
     * @var array<int, string>
     */
    private const INVESTMENT_SLUGS = ['investments', 'fixed-income'];

    /**
     * @var array<int, string>
     */
    private const INTERNAL_TRANSFER_CATEGORIES = ['Same person transfer'];

    /**
     * @var array<int, string>
     */
    private const INTERNAL_TRANSFER_SLUGS = ['same-person-transfer'];

    /**
     * @var array<int, string>
     */
    private const BILL_PAYMENT_CATEGORIES = ['Credit card payment'];

    /**
     * @var array<int, string>
     */
    private const BILL_PAYMENT_SLUGS = ['credit-card-payment'];

    /**
     * @var array<int, string>
     */
    private const MONTH_NAMES = [
        1 => 'Janeiro',
        2 => 'Fevereiro',
        3 => 'Março',
        4 => 'Abril',
        5 => 'Maio',
        6 => 'Junho',
        7 => 'Julho',
        8 => 'Agosto',
        9 => 'Setembro',
        10 => 'Outubro',
        11 => 'Novembro',
        12 => 'Dezembro',
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, Carbon $month): array
    {
        $targetStart = $month->copy()->startOfMonth();
        $targetEnd = $month->copy()->endOfMonth();

        $previousMonth = $month->copy()->startOfMonth()->subMonthNoOverflow();
        $previousStart = $previousMonth->copy()->startOfMonth();
        $previousEnd = $previousMonth->copy()->endOfMonth();

        $currentTransactions = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$targetStart, $targetEnd])
            ->with(['account', 'transactionable'])
            ->orderByDesc('date')
            ->get();

        $previousTransactions = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$previousStart, $previousEnd])
            ->get();

        $cashflow = $this->buildCashflow($currentTransactions, $previousTransactions);
        $categories = $this->buildCategories($user, $targetStart, $currentTransactions, $previousTransactions, $cashflow['expense']);
        [$investments, $useAccountInvestments] = $this->buildInvestments($user, $currentTransactions);
        $creditCards = $this->buildCreditCards($user, $targetStart, $targetEnd, $previousStart, $previousEnd);
        $statement = $this->buildStatement($currentTransactions, $useAccountInvestments);

        return [
            'meta' => [
                'reference_month' => $targetStart->format('Y-m'),
                'month_label' => $this->monthLabel($targetStart),
                'previous_month_label' => $this->monthLabel($previousStart),
                'generated_at' => now()->format('d/m/Y H:i'),
                'user_name' => $user->name,
            ],
            'cashflow' => $cashflow,
            'categories' => $categories,
            'investments' => $investments,
            'credit_cards' => $creditCards,
            'statement' => $statement,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function availableMonthsForUser(User $user): array
    {
        $months = [];
        $current = now()->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $m = $current->copy()->subMonths($i);
            $months[$m->format('Y-m')] = $this->monthLabel($m);
        }

        $txMonths = Transaction::query()
            ->where('user_id', $user->id)
            ->whereNotNull('date')
            ->selectRaw('SUBSTR(date, 1, 7) as ym')
            ->distinct()
            ->pluck('ym');

        $billMonths = CreditCardBill::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', 'future')
            ->whereNotNull('due_date')
            ->selectRaw('SUBSTR(due_date, 1, 7) as ym')
            ->distinct()
            ->pluck('ym');

        foreach ($txMonths->merge($billMonths) as $ym) {
            if (is_string($ym) && preg_match('/^\d{4}-\d{2}$/', $ym) && ! isset($months[$ym])) {
                $months[$ym] = $this->monthLabel(Carbon::createFromFormat('Y-m', $ym)->startOfMonth());
            }
        }

        krsort($months);

        return $months;
    }

    public function monthLabel(Carbon $month): string
    {
        $name = self::MONTH_NAMES[$month->month] ?? $month->format('m');

        return "{$name}/{$month->format('Y')}";
    }

    public function classifyTransaction(Transaction $tx): string
    {
        if ($tx->transaction_type === 'investimento') {
            if (strtoupper((string) $tx->operation_type) === 'BUY' || $tx->direction === 'CREDIT') {
                return 'investment_api_in';
            }

            return 'investment_api_out';
        }

        $merchantCategory = (string) ($tx->merchant_category ?? '');
        $categorySlug = (string) ($tx->category_slug ?? '');

        if (
            in_array($merchantCategory, self::INTERNAL_TRANSFER_CATEGORIES, true)
            || in_array($categorySlug, self::INTERNAL_TRANSFER_SLUGS, true)
        ) {
            return 'internal_transfer';
        }

        if (
            in_array($merchantCategory, self::BILL_PAYMENT_CATEGORIES, true)
            || in_array($categorySlug, self::BILL_PAYMENT_SLUGS, true)
            || ($tx->transaction_type !== 'credito' && preg_match('/^\s*pagamento\s+(de\s+)?fatura\b/i', (string) $tx->description) === 1)
        ) {
            return 'bill_payment';
        }

        if (
            in_array($merchantCategory, self::INVESTMENT_CATEGORIES, true)
            || in_array($categorySlug, self::INVESTMENT_SLUGS, true)
        ) {
            if ($tx->direction === 'DEBIT') {
                return 'investment_in';
            }

            if ($tx->direction === 'CREDIT') {
                return 'investment_out';
            }

            return 'other';
        }

        if ($tx->direction === 'CREDIT') {
            return 'income';
        }

        if ($tx->direction === 'DEBIT') {
            return 'expense';
        }

        return 'other';
    }

    public function percentageDiff(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return null;
        }

        return round(($current - $previous) / $previous, 4);
    }

    /**
     * @param  Collection<int, Transaction>  $currentTransactions
     * @param  Collection<int, Transaction>  $previousTransactions
     * @return array<string, float|null>
     */
    private function buildCashflow(Collection $currentTransactions, Collection $previousTransactions): array
    {
        $income = 0.0;
        $expense = 0.0;

        foreach ($currentTransactions as $tx) {
            $class = $this->classifyTransaction($tx);
            if ($class === 'income') {
                $income += abs((float) $tx->amount);
            } elseif ($class === 'expense') {
                $expense += abs((float) $tx->amount);
            }
        }

        $previousIncome = 0.0;
        $previousExpense = 0.0;

        foreach ($previousTransactions as $tx) {
            $class = $this->classifyTransaction($tx);
            if ($class === 'income') {
                $previousIncome += abs((float) $tx->amount);
            } elseif ($class === 'expense') {
                $previousExpense += abs((float) $tx->amount);
            }
        }

        $income = round($income, 2);
        $expense = round($expense, 2);
        $previousIncome = round($previousIncome, 2);
        $previousExpense = round($previousExpense, 2);

        $netBalance = round($income - $expense, 2);
        $previousNetBalance = round($previousIncome - $previousExpense, 2);

        return [
            'income' => $income,
            'previous_income' => $previousIncome,
            'income_diff' => round($income - $previousIncome, 2),
            'income_diff_pct' => $this->percentageDiff($income, $previousIncome),
            'expense' => $expense,
            'previous_expense' => $previousExpense,
            'expense_diff' => round($expense - $previousExpense, 2),
            'expense_diff_pct' => $this->percentageDiff($expense, $previousExpense),
            'net_balance' => $netBalance,
            'previous_net_balance' => $previousNetBalance,
            'net_balance_diff' => round($netBalance - $previousNetBalance, 2),
            'net_balance_diff_pct' => $this->percentageDiff($netBalance, $previousNetBalance),
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $currentTransactions
     * @param  Collection<int, Transaction>  $previousTransactions
     * @return array{items: array<int, array<string, mixed>>, total: float}
     */
    private function buildCategories(
        User $user,
        Carbon $targetMonth,
        Collection $currentTransactions,
        Collection $previousTransactions,
        float $totalExpense
    ): array {
        $currentTotals = [];
        $currentCounts = [];

        foreach ($currentTransactions as $tx) {
            if ($this->classifyTransaction($tx) !== 'expense') {
                continue;
            }

            $label = $this->resolveCategoryLabel($tx);
            $currentTotals[$label] = ($currentTotals[$label] ?? 0.0) + abs((float) $tx->amount);
            $currentCounts[$label] = ($currentCounts[$label] ?? 0) + 1;
        }

        $previousTotals = [];

        foreach ($previousTransactions as $tx) {
            if ($this->classifyTransaction($tx) !== 'expense') {
                continue;
            }

            $label = $this->resolveCategoryLabel($tx);
            $previousTotals[$label] = ($previousTotals[$label] ?? 0.0) + abs((float) $tx->amount);
        }

        $budgetsByLabel = [];
        $statusLabels = CategoryBudget::statusLabels();

        $budgets = CategoryBudget::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->get();

        foreach ($budgets as $budget) {
            $label = Category::translate($budget->category);
            $budgetsByLabel[$label] = $budget;
        }

        arsort($currentTotals);

        $items = [];
        $categoriesTotal = 0.0;

        foreach ($currentTotals as $label => $total) {
            $total = round($total, 2);
            $prevTotal = round($previousTotals[$label] ?? 0.0, 2);
            $categoriesTotal += $total;

            /** @var CategoryBudget|null $budget */
            $budget = $budgetsByLabel[$label] ?? null;

            $items[] = [
                'label' => $label,
                'count' => $currentCounts[$label] ?? 0,
                'total' => $total,
                'share_pct' => $totalExpense > 0 ? round($total / $totalExpense, 4) : 0.0,
                'previous_total' => $prevTotal,
                'diff' => round($total - $prevTotal, 2),
                'diff_pct' => $this->percentageDiff($total, $prevTotal),
                'budget_limit' => $budget !== null ? round((float) $budget->monthly_limit, 2) : null,
                'budget_status' => $budget !== null
                    ? ($statusLabels[$budget->statusForMonth($targetMonth)] ?? 'Dentro da cota')
                    : null,
            ];
        }

        return [
            'items' => $items,
            'total' => round($categoriesTotal, 2),
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $currentTransactions
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function buildInvestments(User $user, Collection $currentTransactions): array
    {
        $hasAccountMovements = $currentTransactions->contains(
            fn (Transaction $tx): bool => in_array($this->classifyTransaction($tx), ['investment_in', 'investment_out'], true)
        );

        $inClass = $hasAccountMovements ? 'investment_in' : 'investment_api_in';
        $outClass = $hasAccountMovements ? 'investment_out' : 'investment_api_out';

        $inflows = 0.0;
        $inflowsCount = 0;
        $outflows = 0.0;
        $outflowsCount = 0;
        $movements = [];

        foreach ($currentTransactions as $tx) {
            $class = $this->classifyTransaction($tx);

            if ($class !== $inClass && $class !== $outClass) {
                continue;
            }

            $amount = round(abs((float) $tx->amount), 2);
            $isInflow = $class === $inClass;

            if ($isInflow) {
                $inflows += $amount;
                $inflowsCount++;
            } else {
                $outflows += $amount;
                $outflowsCount++;
            }

            $movements[] = [
                'date' => $tx->date ? $tx->date->format('d/m/Y H:i') : '-',
                'movement_type' => $isInflow ? 'Entrada (Aporte)' : 'Saída (Resgate)',
                'account' => $tx->account?->name ?? '-',
                'description' => (string) ($tx->description ?? '-'),
                'amount' => $amount,
                'is_inflow' => $isInflow,
            ];
        }

        $activeInvestments = Investment::query()
            ->where('user_id', $user->id)
            ->where('status', 'ACTIVE')
            ->with('account')
            ->orderByDesc('balance')
            ->get();

        $totalCurrentValue = round((float) $activeInvestments->sum('balance'), 2);
        $portfolio = [];

        foreach ($activeInvestments as $inv) {
            $portfolio[] = [
                'name' => (string) $inv->name,
                'account' => $inv->account?->name ?? '-',
                'type_label' => $inv->type_label,
                'balance' => round((float) $inv->balance, 2),
                'amount_original' => $inv->amount_original !== null ? round((float) $inv->amount_original, 2) : null,
                'amount_profit' => $inv->amount_profit !== null ? round((float) $inv->amount_profit, 2) : null,
            ];
        }

        $inflows = round($inflows, 2);
        $outflows = round($outflows, 2);

        return [
            [
                'source' => $hasAccountMovements ? 'account' : 'investment_api',
                'inflows' => $inflows,
                'inflows_count' => $inflowsCount,
                'outflows' => $outflows,
                'outflows_count' => $outflowsCount,
                'net_balance' => round($inflows - $outflows, 2),
                'total_current_value' => $totalCurrentValue,
                'active_assets_count' => $activeInvestments->count(),
                'movements' => $movements,
                'portfolio' => $portfolio,
            ],
            $hasAccountMovements,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCreditCards(
        User $user,
        Carbon $targetStart,
        Carbon $targetEnd,
        Carbon $previousStart,
        Carbon $previousEnd
    ): array {
        $cards = CreditCard::query()
            ->where('user_id', $user->id)
            ->orderBy('name')
            ->get();

        $bills = CreditCardBill::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', 'future')
            ->where(function ($query) use ($targetStart, $targetEnd, $previousStart, $previousEnd): void {
                $query->whereBetween('due_date', [$targetStart->toDateString(), $targetEnd->toDateString()])
                    ->orWhereBetween('due_date', [$previousStart->toDateString(), $previousEnd->toDateString()]);
            })
            ->orderBy('due_date')
            ->get();

        $currentMonthKey = $targetStart->format('Y-m');
        $previousMonthKey = $previousStart->format('Y-m');

        $currentBillsByCard = [];
        $previousBillsByCard = [];
        $currentBillIds = [];
        $billCardNames = [];
        $cardNamesById = $cards->pluck('name', 'id')->all();

        foreach ($bills as $bill) {
            $ym = $bill->due_date->format('Y-m');

            if ($ym === $currentMonthKey) {
                $currentBillsByCard[$bill->credit_card_id][] = $bill;
                $currentBillIds[] = $bill->id;
                $billCardNames[$bill->id] = $cardNamesById[$bill->credit_card_id] ?? '-';
            } elseif ($ym === $previousMonthKey) {
                $previousBillsByCard[$bill->credit_card_id][] = $bill;
            }
        }

        $items = [];
        $totalCurrent = 0.0;
        $totalPrevious = 0.0;

        foreach ($cards as $card) {
            $currentCardBills = $currentBillsByCard[$card->id] ?? [];
            $previousCardBills = $previousBillsByCard[$card->id] ?? [];

            if ($currentCardBills === [] && $previousCardBills === []) {
                continue;
            }

            $currentAmount = round(array_sum(array_map(fn (CreditCardBill $b): float => (float) $b->total_amount, $currentCardBills)), 2);
            $previousAmount = round(array_sum(array_map(fn (CreditCardBill $b): float => (float) $b->total_amount, $previousCardBills)), 2);

            /** @var CreditCardBill|null $latestCurrent */
            $latestCurrent = $currentCardBills !== [] ? end($currentCardBills) : null;

            $totalCurrent += $currentAmount;
            $totalPrevious += $previousAmount;

            $items[] = [
                'card_id' => $card->id,
                'card_name' => (string) $card->name,
                'status' => $latestCurrent !== null ? $latestCurrent->status_label : '-',
                'closing_date' => $latestCurrent?->closing_date ? $latestCurrent->closing_date->format('d/m/Y') : '-',
                'due_date' => $latestCurrent?->due_date ? $latestCurrent->due_date->format('d/m/Y') : '-',
                'current_amount' => $currentAmount,
                'previous_amount' => $previousAmount,
                'diff' => round($currentAmount - $previousAmount, 2),
                'diff_pct' => $this->percentageDiff($currentAmount, $previousAmount),
            ];
        }

        $billTransactions = [];
        $billTransactionsTotal = 0.0;

        if ($currentBillIds !== []) {
            $txs = Transaction::query()
                ->where('user_id', $user->id)
                ->whereIn('credit_card_bill_id', $currentBillIds)
                ->orderByDesc('date')
                ->get();

            foreach ($txs as $tx) {
                $amount = round(abs((float) $tx->amount), 2);
                $signedAmount = $tx->direction === 'CREDIT' ? -$amount : $amount;

                if ($this->classifyTransaction($tx) !== 'bill_payment') {
                    $billTransactionsTotal += $signedAmount;
                }

                $billTransactions[] = [
                    'date' => $tx->date ? $tx->date->format('d/m/Y H:i') : '-',
                    'card_name' => $billCardNames[$tx->credit_card_bill_id] ?? '-',
                    'description' => (string) ($tx->description ?? '-'),
                    'category' => $this->resolveCategoryLabel($tx),
                    'direction_label' => $this->directionLabel($tx->direction),
                    'amount' => $amount,
                ];
            }
        }

        $totalCurrent = round($totalCurrent, 2);
        $totalPrevious = round($totalPrevious, 2);

        return [
            'items' => $items,
            'total_current' => $totalCurrent,
            'total_previous' => $totalPrevious,
            'total_diff' => round($totalCurrent - $totalPrevious, 2),
            'total_diff_pct' => $this->percentageDiff($totalCurrent, $totalPrevious),
            'bill_transactions' => $billTransactions,
            'bill_transactions_total' => round($billTransactionsTotal, 2),
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $currentTransactions
     * @return array<int, array<string, mixed>>
     */
    private function buildStatement(Collection $currentTransactions, bool $useAccountInvestments): array
    {
        $rows = [];

        foreach ($currentTransactions as $tx) {
            $class = $this->classifyTransaction($tx);

            if ($useAccountInvestments && in_array($class, ['investment_api_in', 'investment_api_out'], true)) {
                continue;
            }

            $origin = match ($tx->transactionable_type) {
                Account::class => 'Conta',
                CreditCard::class => 'Cartão: ' . ($tx->transactionable?->name ?? ''),
                Investment::class => 'Investimento: ' . ($tx->transactionable?->name ?? ''),
                default => class_basename((string) $tx->transactionable_type),
            };

            $rows[] = [
                'date' => $tx->date ? $tx->date->format('d/m/Y H:i') : '-',
                'type_label' => $tx->transaction_type_label,
                'origin' => $origin,
                'account' => $tx->account?->name ?? '-',
                'description' => (string) ($tx->description ?? '-'),
                'category' => $this->resolveCategoryLabel($tx),
                'direction_label' => $this->directionLabel($tx->direction),
                'classification' => $class,
                'classification_label' => $this->classificationLabel($class),
                'amount' => round(abs((float) $tx->amount), 2),
            ];
        }

        return $rows;
    }

    private function resolveCategoryLabel(Transaction $tx): string
    {
        $key = filled($tx->category_slug) ? $tx->category_slug : $tx->merchant_category;

        return filled($key) ? Category::translate($key) : 'Sem categoria';
    }

    private function directionLabel(?string $direction): string
    {
        return match ($direction) {
            'CREDIT' => 'Entrada',
            'DEBIT' => 'Saída',
            default => '-',
        };
    }

    private function classificationLabel(string $classification): string
    {
        return match ($classification) {
            'income' => 'Entrada',
            'expense' => 'Saída (Despesa)',
            'investment_in', 'investment_api_in' => 'Investimento (Aporte)',
            'investment_out', 'investment_api_out' => 'Investimento (Resgate)',
            'bill_payment' => 'Pagamento de fatura (ignorado)',
            'internal_transfer' => 'Transferência própria (ignorada)',
            default => 'Outro',
        };
    }
}
