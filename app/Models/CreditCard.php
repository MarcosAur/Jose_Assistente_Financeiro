<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CreditCard extends Model
{
    use HasFactory;

    protected $table = 'credit_card';

    protected $fillable = [
        'user_id',
        'pluggy_item_id',
        'account_id',
        'pluggy_account_id',
        'name',
        'institution',
        'closing_day',
        'balance',
        'currency',
        'is_active',
    ];

    protected $casts = [
        'closing_day' => 'integer',
        'balance' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function resolveCycleClosingDate(Carbon $date): ?Carbon
    {
        if (! $this->closing_day) {
            return null;
        }

        $d = $date->copy()->startOfDay();
        $closingThisMonth = $d->copy()->day(min($this->closing_day, $d->daysInMonth));

        if ($d->lte($closingThisMonth)) {
            return $closingThisMonth;
        }

        $nextMonth = $d->copy()->startOfMonth()->addMonthNoOverflow();

        return $nextMonth->day(min($this->closing_day, $nextMonth->daysInMonth));
    }

    public function currentOpenClosingDate(?Carbon $today = null): ?Carbon
    {
        return $this->resolveCycleClosingDate(($today ?? now())->copy()->startOfDay());
    }

    public function nextClosingDate(?Carbon $today = null): ?Carbon
    {
        if ($this->closing_day) {
            return $this->currentOpenClosingDate($today);
        }

        $openBill = $this->bills()
            ->where('status', 'open')
            ->orderByDesc('due_date')
            ->first();

        return $openBill?->closing_date ?? $openBill?->due_date;
    }

    public function futureAfterNextClosingTotal(?Carbon $today = null): float
    {
        $nextClosing = $this->nextClosingDate($today);

        if ($nextClosing === null) {
            return 0.0;
        }

        return (float) $this->transactions()
            ->where('direction', 'DEBIT')
            ->whereDate('date', '>', $nextClosing->toDateString())
            ->sum('amount');
    }

    public function calculatedOpenBillAmount(?Carbon $today = null): float
    {
        return max(0.0, round((float) $this->balance - $this->futureAfterNextClosingTotal($today), 2));
    }

    public function resolveBillIdForDate(Carbon $txDate, Collection $bills): ?int
    {
        $cycleClosing = $this->resolveCycleClosingDate($txDate);

        if ($cycleClosing === null) {
            return null;
        }

        $targetMonth = $cycleClosing->format('Y-m');

        $byClosing = $bills->first(
            fn (CreditCardBill $bill): bool => $bill->closing_date !== null
                && $bill->closing_date->format('Y-m') === $targetMonth
        );

        if ($byClosing !== null) {
            return $byClosing->id;
        }

        $byDueDate = $bills
            ->filter(
                fn (CreditCardBill $bill): bool => $bill->due_date->gte($cycleClosing)
                    && $cycleClosing->diffInDays($bill->due_date) <= 35
            )
            ->sortBy('due_date')
            ->first();

        return $byDueDate?->id;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pluggyItem(): BelongsTo
    {
        return $this->belongsTo(PluggyItem::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'transactionable');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(CreditCardBill::class);
    }
}
