<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SavingsBox extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'priority',
        'balance',
        'target_amount',
        'is_active',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'balance' => 'decimal:2',
            'target_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(SavingsBoxMovement::class);
    }

    public function deposit(float $amount, ?string $description = null, ?string $occurredAt = null): SavingsBoxMovement
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor do depósito deve ser maior que zero.');
        }

        return DB::transaction(function () use ($amount, $description, $occurredAt): SavingsBoxMovement {
            $movement = $this->movements()->create([
                'user_id' => $this->user_id,
                'type' => SavingsBoxMovement::TYPE_DEPOSIT,
                'amount' => $amount,
                'occurred_at' => $occurredAt ?: now()->toDateString(),
                'description' => filled($description) ? trim($description) : null,
            ]);

            $this->refresh();

            return $movement;
        });
    }

    public function withdraw(float $amount, ?string $description = null, ?string $occurredAt = null): SavingsBoxMovement
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor do saque deve ser maior que zero.');
        }

        $currentBalance = round((float) $this->fresh()->balance, 2);

        if ($amount > $currentBalance) {
            throw new InvalidArgumentException('Saldo insuficiente nesta caixa para o saque informado.');
        }

        return DB::transaction(function () use ($amount, $description, $occurredAt): SavingsBoxMovement {
            $movement = $this->movements()->create([
                'user_id' => $this->user_id,
                'type' => SavingsBoxMovement::TYPE_WITHDRAWAL,
                'amount' => $amount,
                'occurred_at' => $occurredAt ?: now()->toDateString(),
                'description' => filled($description) ? trim($description) : null,
            ]);

            $this->refresh();

            return $movement;
        });
    }

    public function transferTo(self $destination, float $amount, ?string $description = null, ?string $occurredAt = null): void
    {
        $amount = round($amount, 2);

        if ($destination->id === $this->id) {
            throw new InvalidArgumentException('Selecione uma caixa de destino diferente da origem.');
        }

        if ($destination->user_id !== $this->user_id) {
            throw new InvalidArgumentException('A caixa de destino não pertence ao mesmo usuário.');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor da transferência deve ser maior que zero.');
        }

        $currentBalance = round((float) $this->fresh()->balance, 2);

        if ($amount > $currentBalance) {
            throw new InvalidArgumentException('Saldo insuficiente nesta caixa para a transferência informada.');
        }

        $noteSuffix = filled($description) ? ' — '.trim($description) : '';

        DB::transaction(function () use ($destination, $amount, $noteSuffix, $occurredAt): void {
            $this->withdraw($amount, "Transferência para {$destination->name}{$noteSuffix}", $occurredAt);
            $destination->deposit($amount, "Transferência de {$this->name}{$noteSuffix}", $occurredAt);
        });
    }

    public function recalculateBalance(): float
    {
        $raw = $this->movements()
            ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE -amount END), 0) as computed_balance', [
                SavingsBoxMovement::TYPE_DEPOSIT,
            ])
            ->value('computed_balance');

        $computed = round((float) $raw, 2);

        $this->updateQuietly(['balance' => $computed]);

        return $computed;
    }

    public function progressPercentage(): ?float
    {
        if ($this->target_amount === null || (float) $this->target_amount <= 0) {
            return null;
        }

        return round(((float) $this->balance / (float) $this->target_amount) * 100, 1);
    }

    public function remainingToTarget(): ?float
    {
        if ($this->target_amount === null || (float) $this->target_amount <= 0) {
            return null;
        }

        return max(0.0, round((float) $this->target_amount - (float) $this->balance, 2));
    }

    /**
     * @return array{
     *     active_count: int,
     *     total_balance: float,
     *     total_target: float,
     *     month_deposits: float,
     *     month_withdrawals: float,
     *     month_net: float,
     *     items: array<int, array{name: string, priority: int, balance: float, target_amount: ?float}>
     * }
     */
    public static function summaryForUser(int $userId, ?Carbon $month = null): array
    {
        $targetMonth = ($month ?? now())->copy();

        $activeBoxes = self::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('name')
            ->get(['id', 'name', 'priority', 'balance', 'target_amount']);

        $monthMovements = SavingsBoxMovement::query()
            ->where('user_id', $userId)
            ->whereBetween('occurred_at', [
                $targetMonth->copy()->startOfMonth()->toDateString(),
                $targetMonth->copy()->endOfMonth()->toDateString(),
            ])
            ->get(['type', 'amount']);

        $monthDeposits = round((float) $monthMovements
            ->where('type', SavingsBoxMovement::TYPE_DEPOSIT)
            ->sum('amount'), 2);

        $monthWithdrawals = round((float) $monthMovements
            ->where('type', SavingsBoxMovement::TYPE_WITHDRAWAL)
            ->sum('amount'), 2);

        $totalBalance = round((float) $activeBoxes->sum('balance'), 2);
        $totalTarget = round((float) $activeBoxes->whereNotNull('target_amount')->sum('target_amount'), 2);

        return [
            'active_count' => $activeBoxes->count(),
            'total_balance' => $totalBalance,
            'total_target' => $totalTarget,
            'month_deposits' => $monthDeposits,
            'month_withdrawals' => $monthWithdrawals,
            'month_net' => round($monthDeposits - $monthWithdrawals, 2),
            'items' => $activeBoxes->map(fn (self $box): array => [
                'name' => $box->name,
                'priority' => $box->priority,
                'balance' => round((float) $box->balance, 2),
                'target_amount' => $box->target_amount !== null ? round((float) $box->target_amount, 2) : null,
            ])->values()->all(),
        ];
    }
}
