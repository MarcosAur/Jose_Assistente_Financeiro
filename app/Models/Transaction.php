<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Transaction extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    public const NON_EXPENSE_MERCHANT_CATEGORIES = [
        'Credit card payment',
        'Investments',
        'Fixed income',
        'Transfers',
        'Transfer - PIX',
        'Same person transfer',
        'Third party transfers',
    ];

    protected $fillable = [
        'user_id',
        'account_id',
        'credit_card_bill_id',
        'transactionable_type',
        'transactionable_id',
        'pluggy_transaction_id',
        'transaction_type',
        'direction',
        'operation_type',
        'description',
        'amount',
        'currency',
        'category',
        'merchant_name',
        'merchant_category',
        'category_slug',
        'status',
        'quantity',
        'unit_value',
        'date',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'quantity' => 'decimal:6',
        'unit_value' => 'decimal:4',
        'date' => 'datetime',
        'metadata' => 'array',
    ];

    public static function transactionTypeLabels(): array
    {
        return [
            'credito' => 'Crédito',
            'debito' => 'Débito',
            'pix' => 'PIX',
            'investimento' => 'Investimento',
        ];
    }

    public function getTransactionTypeLabelAttribute(): string
    {
        return self::transactionTypeLabels()[$this->transaction_type] ?? $this->transaction_type;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function creditCardBill(): BelongsTo
    {
        return $this->belongsTo(CreditCardBill::class);
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_slug', 'slug');
    }

    public function transactionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeCreditCardExpenses(
        Builder $query,
        int $userId,
        string $billScope = 'open',
        ?int $creditCardId = null
    ): Builder {
        $query
            ->where('user_id', $userId)
            ->where('transactionable_type', CreditCard::class)
            ->where('transaction_type', 'credito')
            ->where('direction', 'DEBIT')
            ->where(function (Builder $subQuery): void {
                $subQuery->whereNull('merchant_category')
                    ->orWhereNotIn('merchant_category', self::NON_EXPENSE_MERCHANT_CATEGORIES);
            })
            ->when(
                $creditCardId !== null,
                fn (Builder $subQuery): Builder => $subQuery->where('transactionable_id', $creditCardId)
            );

        if ($billScope === 'open') {
            return $query->whereHas(
                'creditCardBill',
                fn (Builder $billQuery): Builder => $billQuery->where('status', 'open')
            );
        }

        if (preg_match('/^\d{4}-\d{2}$/', $billScope) === 1) {
            $month = Carbon::createFromFormat('Y-m', $billScope);

            if ($month !== false) {
                return $query->whereHas(
                    'creditCardBill',
                    fn (Builder $billQuery): Builder => $billQuery->whereBetween('due_date', [
                        $month->copy()->startOfMonth()->toDateString(),
                        $month->copy()->endOfMonth()->toDateString(),
                    ])
                );
            }
        }

        return $query;
    }
}
