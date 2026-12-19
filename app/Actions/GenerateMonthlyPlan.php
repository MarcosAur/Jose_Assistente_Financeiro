<?php

namespace App\Actions;

use App\Models\CreditCardBill;
use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use App\Models\User;
use Carbon\Carbon;

class GenerateMonthlyPlan
{
    public function generate(User $user, string $referenceMonth, string $source = 'previous_month'): int
    {
        $activeItems = RecurringItem::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if ($activeItems->isEmpty()) {
            return 0;
        }

        $existingRecurringIds = MonthlyPlanEntry::query()
            ->where('user_id', $user->id)
            ->where('reference_month', $referenceMonth)
            ->whereNotNull('recurring_item_id')
            ->pluck('recurring_item_id')
            ->all();

        $previousEntriesByItem = collect();

        if ($source === 'previous_month') {
            $previousMonth = Carbon::createFromFormat('Y-m', $referenceMonth)
                ->subMonthNoOverflow()
                ->format('Y-m');

            $previousEntriesByItem = MonthlyPlanEntry::query()
                ->where('user_id', $user->id)
                ->where('reference_month', $previousMonth)
                ->whereNotNull('recurring_item_id')
                ->get()
                ->keyBy('recurring_item_id');
        }

        $monthDate = Carbon::createFromFormat('Y-m', $referenceMonth);
        $created = 0;

        foreach ($activeItems as $item) {
            if (in_array($item->id, $existingRecurringIds, true)) {
                continue;
            }

            $amount = $this->resolveAmount(
                $item,
                $monthDate,
                $source,
                $previousEntriesByItem->get($item->id)
            );

            MonthlyPlanEntry::create([
                'user_id' => $user->id,
                'recurring_item_id' => $item->id,
                'reference_month' => $referenceMonth,
                'type' => $item->type,
                'name' => $item->name,
                'category' => $item->category,
                'due_day' => $item->due_day,
                'amount' => $amount,
                'is_paid' => false,
                'is_active' => true,
            ]);

            $created++;
        }

        return $created;
    }

    private function resolveAmount(
        RecurringItem $item,
        Carbon $monthDate,
        string $source,
        ?MonthlyPlanEntry $previousEntry
    ): float {
        if ($item->credit_card_id !== null) {
            $bill = CreditCardBill::query()
                ->where('credit_card_id', $item->credit_card_id)
                ->whereYear('due_date', $monthDate->year)
                ->whereMonth('due_date', $monthDate->month)
                ->orderByDesc('due_date')
                ->first();

            if ($bill !== null && (float) $bill->total_amount > 0) {
                return (float) $bill->total_amount;
            }
        }

        if ($source === 'previous_month' && $previousEntry !== null) {
            return (float) $previousEntry->amount;
        }

        return (float) $item->default_amount;
    }
}
