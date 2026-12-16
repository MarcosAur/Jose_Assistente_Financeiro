<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditCardBill extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'credit_card_id',
        'pluggy_bill_id',
        'due_date',
        'closing_date',
        'total_amount',
        'minimum_payment_amount',
        'currency',
        'status',
        'allows_installments',
        'finance_charges',
        'payments',
    ];

    protected $casts = [
        'due_date' => 'date',
        'closing_date' => 'date',
        'total_amount' => 'decimal:2',
        'minimum_payment_amount' => 'decimal:2',
        'allows_installments' => 'boolean',
        'finance_charges' => 'array',
        'payments' => 'array',
    ];

    public static function statusLabels(): array
    {
        return [
            'open' => 'Aberta',
            'closed' => 'Fechada',
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditCard(): BelongsTo
    {
        return $this->belongsTo(CreditCard::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
