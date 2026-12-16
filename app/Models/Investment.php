<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Investment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_id',
        'pluggy_item_id',
        'pluggy_investment_id',
        'name',
        'code',
        'isin',
        'type',
        'subtype',
        'status',
        'balance',
        'amount',
        'amount_original',
        'amount_profit',
        'amount_withdrawal',
        'quantity',
        'value',
        'taxes',
        'taxes2',
        'annual_rate',
        'last_month_rate',
        'last_twelve_months_rate',
        'currency',
        'date',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'amount' => 'decimal:2',
        'amount_original' => 'decimal:2',
        'amount_profit' => 'decimal:2',
        'amount_withdrawal' => 'decimal:2',
        'quantity' => 'decimal:6',
        'value' => 'decimal:4',
        'taxes' => 'decimal:2',
        'taxes2' => 'decimal:2',
        'annual_rate' => 'decimal:4',
        'last_month_rate' => 'decimal:4',
        'last_twelve_months_rate' => 'decimal:4',
        'date' => 'datetime',
    ];

    public static function typeLabels(): array
    {
        return [
            'FIXED_INCOME' => 'Renda Fixa',
            'EQUITY' => 'Ações',
            'ETF' => 'ETF',
            'MUTUAL_FUND' => 'Fundo de Investimento',
            'COE' => 'COE',
            'SECURITY' => 'Previdência',
            'OTHER' => 'Outros',
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->type] ?? ($this->type ?? '-');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function pluggyItem(): BelongsTo
    {
        return $this->belongsTo(PluggyItem::class);
    }

    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'transactionable');
    }
}
