<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyPlanEntry extends Model
{
    use HasFactory;

    public const TYPE_EXPENSE = 'expense';

    public const TYPE_INCOME = 'income';

    protected $fillable = [
        'user_id',
        'recurring_item_id',
        'reference_month',
        'type',
        'name',
        'category',
        'due_day',
        'amount',
        'is_paid',
        'is_active',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'due_day' => 'integer',
        'is_paid' => 'boolean',
        'is_active' => 'boolean',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $entry): void {
            if ($entry->is_paid && $entry->paid_at === null) {
                $entry->paid_at = now();
            } elseif (! $entry->is_paid) {
                $entry->paid_at = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_EXPENSE => 'Saída',
            self::TYPE_INCOME => 'Entrada',
        ];
    }

    public static function monthLabel(string $referenceMonth): string
    {
        $parts = explode('-', $referenceMonth);

        if (count($parts) !== 2) {
            return $referenceMonth;
        }

        $months = [
            '01' => 'Jan',
            '02' => 'Fev',
            '03' => 'Mar',
            '04' => 'Abr',
            '05' => 'Mai',
            '06' => 'Jun',
            '07' => 'Jul',
            '08' => 'Ago',
            '09' => 'Set',
            '10' => 'Out',
            '11' => 'Nov',
            '12' => 'Dez',
        ];

        $year = $parts[0];
        $monthName = $months[$parts[1]] ?? $parts[1];

        return "{$monthName}/{$year}";
    }

    /**
     * @return array<string, string>
     */
    public static function availableMonthsForUser(?int $userId): array
    {
        $months = collect();

        $cursor = now()->startOfMonth()->subMonthsNoOverflow(2);
        $end = now()->startOfMonth()->addMonthsNoOverflow(4);

        while ($cursor->lte($end)) {
            $months->push($cursor->format('Y-m'));
            $cursor->addMonthNoOverflow();
        }

        if ($userId !== null) {
            $dbMonths = self::query()
                ->where('user_id', $userId)
                ->distinct()
                ->pluck('reference_month');

            $months = $months->merge($dbMonths);
        }

        return $months
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->mapWithKeys(fn (string $month): array => [$month => self::monthLabel($month)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function editableMonths(): array
    {
        $current = now()->startOfMonth()->format('Y-m');
        $next = now()->startOfMonth()->addMonthNoOverflow()->format('Y-m');

        return [
            $next => self::monthLabel($next),
            $current => self::monthLabel($current),
        ];
    }

    public static function isMonthEditable(string $referenceMonth): bool
    {
        return array_key_exists($referenceMonth, self::editableMonths());
    }

    public function isEditable(): bool
    {
        return self::isMonthEditable($this->reference_month);
    }

    /**
     * @return array{income: float, expense: float, unpaid_expense: float, balance: float}
     */
    public static function summaryForMonth(int $userId, string $referenceMonth, ?bool $isActive = true): array
    {
        $entries = self::query()
            ->where('user_id', $userId)
            ->where('reference_month', $referenceMonth)
            ->when($isActive !== null, fn ($query) => $query->where('is_active', $isActive))
            ->get(['type', 'amount', 'is_paid']);

        $income = round((float) $entries
            ->where('type', self::TYPE_INCOME)
            ->sum('amount'), 2);

        $expenseEntries = $entries->where('type', self::TYPE_EXPENSE);

        $expense = round((float) $expenseEntries->sum('amount'), 2);
        $unpaidExpense = round((float) $expenseEntries->where('is_paid', false)->sum('amount'), 2);

        return [
            'income' => $income,
            'expense' => $expense,
            'unpaid_expense' => $unpaidExpense,
            'balance' => round($income - $expense, 2),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recurringItem(): BelongsTo
    {
        return $this->belongsTo(RecurringItem::class);
    }
}
