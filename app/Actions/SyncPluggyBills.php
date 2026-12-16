<?php

namespace App\Actions;

use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\User;
use App\Services\Pluggy\PluggyClient;
use Carbon\Carbon;

class SyncPluggyBills
{
    public function __construct(private PluggyClient $client)
    {
    }

    public function syncForUser(User $user): int
    {
        $count = 0;

        foreach ($user->creditCards()->whereNotNull('pluggy_account_id')->get() as $creditCard) {
            $count += $this->syncForCreditCard($creditCard);
        }

        return $count;
    }

    public function syncForCreditCard(CreditCard $creditCard): int
    {
        if (blank($creditCard->pluggy_account_id)) {
            return 0;
        }

        $remoteBills = $this->client->getBills($creditCard->pluggy_account_id);
        CreditCardBill::where('credit_card_id', $creditCard->id)
            ->where('status', 'future')
            ->delete();
        $count = 0;
        $today = now()->startOfDay();
        $hasRealOpenBill = false;

        foreach ($remoteBills as $remote) {
            $dueDate = Carbon::parse($remote['dueDate']);
            $closingDate = filled($remote['billClosingDate'] ?? null)
                ? Carbon::parse($remote['billClosingDate'])
                : null;

            if ($closingDate === null && $creditCard->closing_day) {
                $candidateClosing = $dueDate->copy()->day(min($creditCard->closing_day, $dueDate->daysInMonth));
                if ($candidateClosing->gt($dueDate)) {
                    $prevMonth = $dueDate->copy()->startOfMonth()->subMonthNoOverflow();
                    $candidateClosing = $prevMonth->day(min($creditCard->closing_day, $prevMonth->daysInMonth));
                }
                $closingDate = $candidateClosing;
            }

            $isClosed = ! empty($remote['payments'])
                || $dueDate->lt($today)
                || ($closingDate !== null && $closingDate->lte($today));

            $status = $isClosed ? 'closed' : 'open';
            if ($status === 'open') {
                $hasRealOpenBill = true;
            }

            CreditCardBill::updateOrCreate(
                ['pluggy_bill_id' => $remote['id']],
                [
                    'user_id' => $creditCard->user_id,
                    'credit_card_id' => $creditCard->id,
                    'due_date' => $dueDate->toDateString(),
                    'closing_date' => $closingDate?->toDateString(),
                    'total_amount' => $status === 'open'
                        ? $creditCard->calculatedOpenBillAmount($today)
                        : ($remote['totalAmount'] ?? 0),
                    'minimum_payment_amount' => $remote['minimumPaymentAmount'] ?? null,
                    'currency' => $remote['totalAmountCurrencyCode'] ?? 'BRL',
                    'status' => $status,
                    'allows_installments' => $remote['allowsInstallments'] ?? null,
                    'finance_charges' => $remote['financeCharges'] ?? null,
                    'payments' => $remote['payments'] ?? null,
                ]
            );

            $count++;
        }

        $syntheticId = 'open-' . $creditCard->pluggy_account_id;

        if ($hasRealOpenBill) {
            CreditCardBill::where('pluggy_bill_id', $syntheticId)->delete();
        } else {
            $lastClosed = CreditCardBill::query()
                ->where('credit_card_id', $creditCard->id)
                ->where('pluggy_bill_id', '!=', $syntheticId)
                ->orderByDesc('due_date')
                ->first();

            if ($creditCard->closing_day) {
                $openClosingDate = $creditCard->currentOpenClosingDate($today);

                if ($lastClosed !== null) {
                    $openDueDate = $lastClosed->due_date->copy();
                    while ($openDueDate->lt($openClosingDate)) {
                        $openDueDate->addMonthNoOverflow();
                    }
                } else {
                    $openDueDate = $openClosingDate->copy()->addDays(7);
                }
            } elseif ($lastClosed !== null) {
                $openDueDate = $lastClosed->due_date->copy();
                $openClosingDate = $lastClosed->closing_date?->copy();

                while ($openDueDate->lt($today)) {
                    $openDueDate->addMonthNoOverflow();
                    $openClosingDate?->addMonthNoOverflow();
                }
            } else {
                $openDueDate = now()->endOfMonth();
                $openClosingDate = null;
            }

            CreditCardBill::updateOrCreate(
                ['pluggy_bill_id' => $syntheticId],
                [
                    'user_id' => $creditCard->user_id,
                    'credit_card_id' => $creditCard->id,
                    'due_date' => $openDueDate->toDateString(),
                    'closing_date' => $openClosingDate?->toDateString(),
                    'total_amount' => $creditCard->calculatedOpenBillAmount($today),
                    'currency' => $creditCard->currency ?? 'BRL',
                    'status' => 'open',
                ]
            );

            $count++;
        }

        return $count;
    }
}
