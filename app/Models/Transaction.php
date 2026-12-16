<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Transaction extends Model
{
    use HasFactory;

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
}
