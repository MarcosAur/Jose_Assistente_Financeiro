<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringItem extends Model
{
    use HasFactory;

    public const TYPE_EXPENSE = 'expense';

    public const TYPE_INCOME = 'income';

    protected $fillable = [
        'user_id',
        'credit_card_id',
        'type',
        'name',
        'category',
        'default_amount',
        'due_day',
        'is_active',
        'sort_order',
        'notes',
    ];

    protected $casts = [
        'default_amount' => 'decimal:2',
        'due_day' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_EXPENSE => 'Despesa',
            self::TYPE_INCOME => 'Receita',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            'Casa' => 'Casa',
            'Pessoal' => 'Pessoal',
            'Carro' => 'Carro',
            'Religioso' => 'Religioso',
            'Metas Gerais' => 'Metas Gerais',
            'Outros' => 'Outros',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditCard(): BelongsTo
    {
        return $this->belongsTo(CreditCard::class);
    }

    public function monthlyEntries(): HasMany
    {
        return $this->hasMany(MonthlyPlanEntry::class);
    }
}
