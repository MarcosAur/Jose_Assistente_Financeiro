<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CategoryBudget extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'category',
        'monthly_limit',
        'notify_on_threshold',
        'alert_threshold',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $budget): void {
            if (! $budget->notify_on_threshold) {
                $budget->alert_threshold = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_limit' => 'decimal:2',
            'notify_on_threshold' => 'boolean',
            'alert_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'ok' => 'Dentro da cota',
            'warning' => 'Próximo do limite',
            'exceeded' => 'Cota estourada',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function availableBillScopes(int $userId): array
    {
        $scopes = ['open' => 'Fatura Aberta Atual'];

        $dueDates = CreditCardBill::query()
            ->where('user_id', $userId)
            ->orderByDesc('due_date')
            ->pluck('due_date');

        foreach ($dueDates as $dueDate) {
            $key = $dueDate->format('Y-m');

            if (! array_key_exists($key, $scopes)) {
                $scopes[$key] = 'Fatura '.MonthlyPlanEntry::monthLabel($key);
            }
        }

        return $scopes;
    }

    public static function billScopeLabel(string $billScope): string
    {
        if ($billScope === 'open') {
            return 'Fatura Aberta Atual';
        }

        return 'Fatura '.MonthlyPlanEntry::monthLabel($billScope);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function spentInBillScope(string $billScope = 'open', ?int $creditCardId = null): float
    {
        $identifiers = self::identifiersForCategoryName($this->category, Category::query()->get(['slug', 'pluggy_name', 'title']));
        $slugs = array_keys($identifiers['slugs']);
        $names = array_keys($identifiers['names']);

        $sum = Transaction::query()
            ->creditCardExpenses($this->user_id, $billScope, $creditCardId)
            ->where(function (Builder $query) use ($slugs, $names): void {
                if ($slugs !== []) {
                    $query->whereIn('category_slug', $slugs)
                        ->orWhereIn('merchant_category', $names);
                } else {
                    $query->whereIn('merchant_category', $names);
                }
            })
            ->sum(DB::raw('ABS(amount)'));

        return round((float) $sum, 2);
    }

    public function remainingAmount(string $billScope = 'open', ?int $creditCardId = null): float
    {
        return round((float) $this->monthly_limit - $this->spentInBillScope($billScope, $creditCardId), 2);
    }

    public function availableAmount(string $billScope = 'open', ?int $creditCardId = null): float
    {
        return max(0.0, $this->remainingAmount($billScope, $creditCardId));
    }

    public function usagePercentage(string $billScope = 'open', ?int $creditCardId = null): float
    {
        return self::calculatePercentage(
            $this->spentInBillScope($billScope, $creditCardId),
            (float) $this->monthly_limit
        );
    }

    public function statusForScope(string $billScope = 'open', ?int $creditCardId = null): string
    {
        return $this->resolveStatusFromPercentage(
            $this->usagePercentage($billScope, $creditCardId)
        );
    }

    public function resolveStatusFromPercentage(float $percentage): string
    {
        if ($percentage >= 100) {
            return 'exceeded';
        }

        if ($this->notify_on_threshold && $this->alert_threshold !== null && $percentage >= $this->alert_threshold) {
            return 'warning';
        }

        return 'ok';
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return array{slugs: array<string, true>, names: array<string, true>}
     */
    private static function identifiersForCategoryName(string $categoryName, Collection $categories): array
    {
        $slugs = [];
        $names = [$categoryName => true];

        $matched = $categories->first(
            fn (Category $cat): bool => $cat->pluggy_name === $categoryName
                || $cat->title === $categoryName
                || $cat->slug === $categoryName
        );

        if ($matched !== null) {
            $slugs[$matched->slug] = true;
            $names[$matched->title] = true;

            if (filled($matched->pluggy_name)) {
                $names[$matched->pluggy_name] = true;
            }
        }

        return [
            'slugs' => $slugs,
            'names' => $names,
        ];
    }

    /**
     * @return array{
     *     active_budgets_count: int,
     *     total_limit: float,
     *     spent_in_budgets: float,
     *     remaining_in_budgets: float,
     *     available_in_budgets: float,
     *     usage_percentage: float,
     *     spent_outside_budgets: float,
     *     outside_transactions_count: int,
     *     outside_categories_count: int,
     *     total_spent: float,
     *     items: array<int, array{
     *         id: int,
     *         category: string,
     *         category_label: string,
     *         monthly_limit: float,
     *         spent: float,
     *         remaining: float,
     *         available: float,
     *         usage_percentage: float,
     *         status: string,
     *         notify_on_threshold: bool,
     *         alert_threshold: ?int
     *     }>,
     *     alerts: array<int, array{
     *         id: int,
     *         category: string,
     *         category_label: string,
     *         monthly_limit: float,
     *         spent: float,
     *         remaining: float,
     *         available: float,
     *         usage_percentage: float,
     *         status: string,
     *         notify_on_threshold: bool,
     *         alert_threshold: ?int
     *     }>
     * }
     */
    public static function summaryForScope(int $userId, string $billScope = 'open', ?int $creditCardId = null): array
    {
        $activeBudgets = self::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('category')
            ->get();

        $categories = Category::query()->get(['slug', 'pluggy_name', 'title']);
        $transactions = Transaction::query()
            ->creditCardExpenses($userId, $billScope, $creditCardId)
            ->get(['category_slug', 'merchant_category', 'amount']);

        $budgetMatchers = [];
        $spentByBudgetId = [];

        foreach ($activeBudgets as $budget) {
            $budgetMatchers[$budget->id] = self::identifiersForCategoryName($budget->category, $categories);
            $spentByBudgetId[$budget->id] = 0.0;
        }

        $spentInBudgets = 0.0;
        $spentOutsideBudgets = 0.0;
        $outsideTransactionsCount = 0;
        $outsideCategories = [];

        foreach ($transactions as $tx) {
            $amount = abs((float) $tx->amount);
            $matchedBudgetId = null;

            foreach ($budgetMatchers as $budgetId => $identifiers) {
                $matchesSlug = filled($tx->category_slug) && isset($identifiers['slugs'][$tx->category_slug]);
                $matchesName = filled($tx->merchant_category) && isset($identifiers['names'][$tx->merchant_category]);

                if ($matchesSlug || $matchesName) {
                    $matchedBudgetId = $budgetId;
                    break;
                }
            }

            if ($matchedBudgetId !== null) {
                $spentByBudgetId[$matchedBudgetId] += $amount;
                $spentInBudgets += $amount;
            } else {
                $spentOutsideBudgets += $amount;
                $outsideTransactionsCount++;

                $label = ($tx->category_slug || $tx->merchant_category)
                    ? Category::translate($tx->category_slug ?: $tx->merchant_category)
                    : 'Sem categoria';
                $outsideCategories[$label] = true;
            }
        }

        $items = [];
        $alerts = [];
        $totalLimit = 0.0;
        $availableInBudgets = 0.0;

        foreach ($activeBudgets as $budget) {
            $limit = round((float) $budget->monthly_limit, 2);
            $spent = round($spentByBudgetId[$budget->id], 2);
            $remaining = round($limit - $spent, 2);
            $available = max(0.0, $remaining);
            $pct = self::calculatePercentage($spent, $limit);
            $status = $budget->resolveStatusFromPercentage($pct);

            $totalLimit += $limit;
            $availableInBudgets += $available;

            $item = [
                'id' => $budget->id,
                'category' => $budget->category,
                'category_label' => Category::translate($budget->category),
                'monthly_limit' => $limit,
                'spent' => $spent,
                'remaining' => $remaining,
                'available' => $available,
                'usage_percentage' => $pct,
                'status' => $status,
                'notify_on_threshold' => (bool) $budget->notify_on_threshold,
                'alert_threshold' => $budget->alert_threshold,
            ];

            $items[] = $item;

            if ($budget->notify_on_threshold && in_array($status, ['warning', 'exceeded'], true)) {
                $alerts[] = $item;
            }
        }

        usort($items, fn (array $a, array $b): int => strcmp($a['category_label'], $b['category_label']));

        $totalLimit = round($totalLimit, 2);
        $spentInBudgets = round($spentInBudgets, 2);
        $spentOutsideBudgets = round($spentOutsideBudgets, 2);
        $availableInBudgets = round($availableInBudgets, 2);
        $remainingInBudgets = round($totalLimit - $spentInBudgets, 2);
        $totalSpent = round($spentInBudgets + $spentOutsideBudgets, 2);
        $usagePercentage = self::calculatePercentage($spentInBudgets, $totalLimit);

        return [
            'active_budgets_count' => $activeBudgets->count(),
            'total_limit' => $totalLimit,
            'spent_in_budgets' => $spentInBudgets,
            'remaining_in_budgets' => $remainingInBudgets,
            'available_in_budgets' => $availableInBudgets,
            'usage_percentage' => $usagePercentage,
            'spent_outside_budgets' => $spentOutsideBudgets,
            'outside_transactions_count' => $outsideTransactionsCount,
            'outside_categories_count' => count($outsideCategories),
            'total_spent' => $totalSpent,
            'items' => $items,
            'alerts' => $alerts,
        ];
    }

    /**
     * @return array{datasets: array<int, array<string, mixed>>, labels: array<int, string>}
     */
    public static function buildBarChartData(int $userId, string $billScope = 'open', ?int $creditCardId = null): array
    {
        $summary = self::summaryForScope($userId, $billScope, $creditCardId);

        $labels = [];
        $spentData = [];
        $availableData = [];
        $spentColors = [];

        foreach ($summary['items'] as $item) {
            $labels[] = $item['category_label'];
            $spentData[] = $item['spent'];
            $availableData[] = $item['available'];
            $spentColors[] = match ($item['status']) {
                'exceeded' => '#ef4444',
                'warning' => '#f59e0b',
                default => '#3b82f6',
            };
        }

        return [
            'datasets' => [
                [
                    'label' => 'Gasto no Cartão (R$)',
                    'data' => $spentData,
                    'backgroundColor' => $spentColors,
                ],
                [
                    'label' => 'Ainda Disponível (R$)',
                    'data' => $availableData,
                    'backgroundColor' => '#10b981',
                ],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * @return array{datasets: array<int, array<string, mixed>>, labels: array<int, string>}
     */
    public static function buildOverviewChartData(int $userId, string $billScope = 'open', ?int $creditCardId = null): array
    {
        $summary = self::summaryForScope($userId, $billScope, $creditCardId);

        if ($summary['active_budgets_count'] === 0) {
            return [
                'datasets' => [],
                'labels' => [],
            ];
        }

        $spentWithinLimit = min($summary['spent_in_budgets'], $summary['total_limit']);
        $available = max(0.0, round($summary['total_limit'] - $summary['spent_in_budgets'], 2));
        $exceeded = max(0.0, round($summary['spent_in_budgets'] - $summary['total_limit'], 2));

        $labels = ['Gasto no Cartão (R$)', 'Disponível para Gastar (R$)'];
        $data = [round($spentWithinLimit, 2), $available];
        $colors = ['#3b82f6', '#10b981'];

        if ($exceeded > 0) {
            $labels[] = 'Excedido (R$)';
            $data[] = $exceeded;
            $colors[] = '#ef4444';
        }

        return [
            'datasets' => [
                [
                    'label' => 'Metas de Gasto',
                    'data' => $data,
                    'backgroundColor' => $colors,
                ],
            ],
            'labels' => $labels,
        ];
    }

    private static function calculatePercentage(float $spent, float $limit): float
    {
        if ($limit <= 0) {
            return 0.0;
        }

        return round(($spent / $limit) * 100, 1);
    }
}
