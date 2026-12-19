<?php

namespace App\Models;

use App\Services\Reports\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class CategoryBudget extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'category',
        'monthly_limit',
        'alert_threshold',
        'is_active',
    ];

    protected $casts = [
        'monthly_limit' => 'decimal:2',
        'alert_threshold' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function statusLabels(): array
    {
        return [
            'ok' => 'Dentro da cota',
            'warning' => 'Próximo do limite',
            'exceeded' => 'Cota estourada',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function spentInMonth(?Carbon $month = null): float
    {
        $target = ($month ?? now())->copy();
        $category = Category::query()
            ->where('pluggy_name', $this->category)
            ->orWhere('title', $this->category)
            ->orWhere('slug', $this->category)
            ->first();

        $sum = Transaction::query()
            ->where('user_id', $this->user_id)
            ->where('direction', 'DEBIT')
            ->where('transaction_type', '!=', 'investimento')
            ->where(function ($query) use ($category): void {
                if ($category !== null) {
                    $query->where('category_slug', $category->slug)
                        ->orWhere('merchant_category', $this->category);
                } else {
                    $query->where('merchant_category', $this->category);
                }
            })
            ->whereBetween('date', [$target->copy()->startOfMonth(), $target->copy()->endOfMonth()])
            ->sum(DB::raw('ABS(amount)'));

        return round((float) $sum, 2);
    }

    public function usagePercentage(?Carbon $month = null): float
    {
        if ((float) $this->monthly_limit <= 0) {
            return 0.0;
        }

        return round(($this->spentInMonth($month) / (float) $this->monthly_limit) * 100, 1);
    }

    public function remainingAmount(?Carbon $month = null): float
    {
        return round((float) $this->monthly_limit - $this->spentInMonth($month), 2);
    }

    public function statusForMonth(?Carbon $month = null): string
    {
        $pct = $this->usagePercentage($month);

        if ($pct >= 100) {
            return 'exceeded';
        }

        if ($pct >= $this->alert_threshold) {
            return 'warning';
        }

        return 'ok';
    }

    /**
     * @return array{slugs: array<string, true>, names: array<string, true>}
     */
    public static function activeBudgetCategoryIdentifiers(int $userId): array
    {
        $activeBudgets = self::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->get(['category']);

        $categories = Category::query()->get(['slug', 'pluggy_name', 'title']);
        $slugs = [];
        $names = [];

        foreach ($activeBudgets as $budget) {
            $names[$budget->category] = true;

            $matched = $categories->first(
                fn (Category $cat): bool => $cat->pluggy_name === $budget->category
                    || $cat->title === $budget->category
                    || $cat->slug === $budget->category
            );

            if ($matched !== null) {
                $slugs[$matched->slug] = true;
                $names[$matched->title] = true;

                if (filled($matched->pluggy_name)) {
                    $names[$matched->pluggy_name] = true;
                }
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
     *     usage_percentage: float,
     *     spent_outside_budgets: float,
     *     outside_transactions_count: int,
     *     outside_categories_count: int,
     *     total_spent: float
     * }
     */
    public static function summaryForMonth(int $userId, ?Carbon $month = null): array
    {
        $target = ($month ?? now())->copy();

        $activeBudgets = self::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->get();

        $totalLimit = round((float) $activeBudgets->sum('monthly_limit'), 2);
        $identifiers = self::activeBudgetCategoryIdentifiers($userId);
        $budgetSlugs = $identifiers['slugs'];
        $budgetNames = $identifiers['names'];

        $reportService = app(MonthlyReportService::class);

        $transactions = Transaction::query()
            ->where('user_id', $userId)
            ->whereBetween('date', [$target->copy()->startOfMonth(), $target->copy()->endOfMonth()])
            ->get();

        $spentInBudgets = 0.0;
        $spentOutsideBudgets = 0.0;
        $outsideTransactionsCount = 0;
        $outsideCategories = [];

        foreach ($transactions as $tx) {
            if ($reportService->classifyTransaction($tx) !== 'expense') {
                continue;
            }

            $amount = abs((float) $tx->amount);
            $inBudget = (filled($tx->category_slug) && isset($budgetSlugs[$tx->category_slug]))
                || (filled($tx->merchant_category) && isset($budgetNames[$tx->merchant_category]));

            if ($inBudget) {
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

        $spentInBudgets = round($spentInBudgets, 2);
        $spentOutsideBudgets = round($spentOutsideBudgets, 2);
        $totalSpent = round($spentInBudgets + $spentOutsideBudgets, 2);
        $remainingInBudgets = round($totalLimit - $spentInBudgets, 2);
        $usagePercentage = $totalLimit > 0 ? round(($spentInBudgets / $totalLimit) * 100, 1) : 0.0;

        return [
            'active_budgets_count' => $activeBudgets->count(),
            'total_limit' => $totalLimit,
            'spent_in_budgets' => $spentInBudgets,
            'remaining_in_budgets' => $remainingInBudgets,
            'usage_percentage' => $usagePercentage,
            'spent_outside_budgets' => $spentOutsideBudgets,
            'outside_transactions_count' => $outsideTransactionsCount,
            'outside_categories_count' => count($outsideCategories),
            'total_spent' => $totalSpent,
        ];
    }
}
