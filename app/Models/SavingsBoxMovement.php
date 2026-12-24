<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsBoxMovement extends Model
{
    use HasFactory;

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_WITHDRAWAL = 'withdrawal';

    protected $fillable = [
        'user_id',
        'savings_box_id',
        'type',
        'amount',
        'occurred_at',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (self $movement): void {
            $movement->savingsBox?->recalculateBalance();
        });

        static::deleted(function (self $movement): void {
            $movement->savingsBox?->recalculateBalance();
        });
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_DEPOSIT => 'Depósito',
            self::TYPE_WITHDRAWAL => 'Saque',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savingsBox(): BelongsTo
    {
        return $this->belongsTo(SavingsBox::class);
    }
}
