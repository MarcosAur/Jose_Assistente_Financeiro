<?php

namespace App\Models;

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

        $sum = Transaction::query()
            ->where('user_id', $this->user_id)
            ->where('direction', 'DEBIT')
            ->where('merchant_category', $this->category)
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
}
