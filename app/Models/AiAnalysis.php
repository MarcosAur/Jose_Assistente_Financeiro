<?php

namespace App\Models;

use App\Services\Reports\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalysis extends Model
{
    use HasFactory;

    public const FOCUS_BALANCED = 'balanced';

    public const FOCUS_AGGRESSIVE_SAVING = 'aggressive_saving';

    public const FOCUS_INVESTING = 'investing';

    public const FOCUS_LEISURE = 'leisure';

    public const FOCUS_DEBT_REDUCTION = 'debt_reduction';

    public const DIRECTION_INCREASE = 'increase';

    public const DIRECTION_KEEP = 'keep';

    public const DIRECTION_REDUCE = 'reduce';

    public const DIRECTION_ESSENTIAL = 'essential';

    protected $fillable = [
        'user_id',
        'target_month',
        'history_months',
        'model',
        'focus_mode',
        'savings_goal',
        'category_preferences',
        'custom_instructions',
        'context_snapshot',
        'response_text',
        'status',
        'error_message',
        'prompt_tokens',
        'completion_tokens',
    ];

    protected $casts = [
        'history_months' => 'integer',
        'savings_goal' => 'decimal:2',
        'category_preferences' => 'array',
        'context_snapshot' => 'array',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
    ];

    /**
     * @return array<string, string>
     */
    public static function focusModeLabels(): array
    {
        return [
            self::FOCUS_BALANCED => 'Equilibrado (reduzir excessos)',
            self::FOCUS_AGGRESSIVE_SAVING => 'Economia máxima',
            self::FOCUS_INVESTING => 'Aumentar investimentos',
            self::FOCUS_LEISURE => 'Mais lazer com controle',
            self::FOCUS_DEBT_REDUCTION => 'Reduzir fatura / dívidas',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function directionLabels(): array
    {
        return [
            self::DIRECTION_INCREASE => 'Aumentar',
            self::DIRECTION_KEEP => 'Manter',
            self::DIRECTION_REDUCE => 'Reduzir',
            self::DIRECTION_ESSENTIAL => 'Essencial (não cortar)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function targetMonthOptions(): array
    {
        $reportService = app(MonthlyReportService::class);
        $options = [];
        $cursor = now()->startOfMonth();

        for ($i = 0; $i <= 4; $i++) {
            $m = $cursor->copy()->addMonthsNoOverflow($i);
            $options[$m->format('Y-m')] = $reportService->monthLabel($m);
        }

        return $options;
    }

    public function getFocusModeLabelAttribute(): string
    {
        return self::focusModeLabels()[$this->focus_mode] ?? $this->focus_mode;
    }

    public function getTargetMonthLabelAttribute(): string
    {
        if (! preg_match('/^\d{4}-\d{2}$/', (string) $this->target_month)) {
            return (string) $this->target_month;
        }

        return app(MonthlyReportService::class)->monthLabel(
            Carbon::createFromFormat('Y-m', $this->target_month)->startOfMonth()
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
