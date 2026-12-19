<?php

namespace App\Actions;

use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryRule;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Pluggy\PluggyClient;
use Carbon\Carbon;

class SyncPluggyTransactions
{
    public function __construct(private PluggyClient $client)
    {
    }

    public function syncForUser(User $user): int
    {
        $count = 0;

        foreach ($user->accounts()->whereNotNull('pluggy_account_id')->get() as $account) {
            $count += $this->syncForAccount($account);
        }

        foreach ($user->creditCards()->whereNotNull('pluggy_account_id')->get() as $creditCard) {
            $count += $this->syncForCreditCard($creditCard);
        }

        foreach ($user->investments()->whereNotNull('pluggy_investment_id')->get() as $investment) {
            $count += $this->syncForInvestment($investment);
        }

        return $count;
    }

    public function syncForAccount(Account $account): int
    {
        if (blank($account->pluggy_account_id)) {
            return 0;
        }

        $remotes = $this->client->getTransactions($account->pluggy_account_id);
        $userRules = CategoryRule::query()->where('user_id', $account->user_id)->get();
        $count = 0;

        foreach ($remotes as $remote) {
            $description = $remote['description'] ?? $remote['descriptionRaw'] ?? null;
            $merchantName = $remote['merchant']['name'] ?? $remote['merchant']['businessName'] ?? null;
            $rule = CategoryRule::findForTransaction($account->user_id, $description, $merchantName, $userRules);

            if ($rule !== null) {
                $merchantCategory = $rule->merchant_category;
                $categorySlug = $rule->category_slug;
            } else {
                $merchantCategory = $remote['merchant']['category'] ?? $remote['category'] ?? null;
                $categorySlug = Category::ensureForPluggyName($merchantCategory)?->slug;
            }

            Transaction::updateOrCreate(
                ['pluggy_transaction_id' => $remote['id']],
                [
                    'user_id' => $account->user_id,
                    'account_id' => $account->id,
                    'transactionable_type' => Account::class,
                    'transactionable_id' => $account->id,
                    'transaction_type' => $this->classifyAccountTransaction($remote),
                    'direction' => $remote['type'] ?? null,
                    'operation_type' => null,
                    'description' => $description,
                    'amount' => $remote['amount'] ?? null,
                    'currency' => $remote['currencyCode'] ?? 'BRL',
                    'category' => $remote['category'] ?? null,
                    'merchant_name' => $merchantName,
                    'merchant_category' => $merchantCategory,
                    'category_slug' => $categorySlug,
                    'status' => $remote['status'] ?? null,
                    'date' => $remote['date'],
                    'metadata' => array_filter([
                        'providerCode' => $remote['providerCode'] ?? null,
                        'paymentData' => $remote['paymentData'] ?? null,
                        'merchant' => $remote['merchant'] ?? null,
                        'creditCardMetadata' => $remote['creditCardMetadata'] ?? null,
                    ], fn ($v) => $v !== null),
                ]
            );

            $count++;
        }

        return $count;
    }

    public function syncForCreditCard(CreditCard $creditCard): int
    {
        if (blank($creditCard->pluggy_account_id)) {
            return 0;
        }

        $remotes = $this->client->getTransactions($creditCard->pluggy_account_id);
        $bills = CreditCardBill::query()
            ->where('credit_card_id', $creditCard->id)
            ->orderBy('due_date')
            ->get();
        $billMap = $bills->pluck('id', 'pluggy_bill_id')->all();
        $openBill = $bills
            ->where('status', 'open')
            ->sortByDesc('due_date')
            ->first();
        $openBillId = $openBill?->id;
        $openClosing = $openBill?->closing_date
            ?? ($creditCard->closing_day ? $creditCard->currentOpenClosingDate() : null);
        $lastClosed = $bills
            ->where('status', 'closed')
            ->sortByDesc('due_date')
            ->first();
        $lastClosedCutoff = $lastClosed?->closing_date ?? $lastClosed?->due_date;
        $userRules = CategoryRule::query()->where('user_id', $creditCard->user_id)->get();
        $count = 0;

        foreach ($remotes as $remote) {
            $pluggyBillId = $remote['creditCardMetadata']['billId'] ?? null;
            $txDate = Carbon::parse($remote['date']);
            $billId = null;

            if ($creditCard->closing_day) {
                $billId = $creditCard->resolveBillIdForDate($txDate, $bills);
            }

            if ($billId === null && filled($pluggyBillId)) {
                if ($openClosing === null || $txDate->lte($openClosing)) {
                    $billId = $billMap[$pluggyBillId] ?? null;
                }
            }

            if ($billId === null && ! $creditCard->closing_day && $openBillId !== null) {
                if (($lastClosedCutoff === null || $txDate->gt($lastClosedCutoff)) && ($openClosing === null || $txDate->lte($openClosing))) {
                    $billId = $openBillId;
                }
            }

            $description = $remote['description'] ?? $remote['descriptionRaw'] ?? null;
            $merchantName = $remote['merchant']['name'] ?? $remote['merchant']['businessName'] ?? null;
            $rule = CategoryRule::findForTransaction($creditCard->user_id, $description, $merchantName, $userRules);

            if ($rule !== null) {
                $merchantCategory = $rule->merchant_category;
                $categorySlug = $rule->category_slug;
            } else {
                $merchantCategory = $remote['merchant']['category'] ?? $remote['category'] ?? null;
                $categorySlug = Category::ensureForPluggyName($merchantCategory)?->slug;
            }

            Transaction::updateOrCreate(
                ['pluggy_transaction_id' => $remote['id']],
                [
                    'user_id' => $creditCard->user_id,
                    'account_id' => $creditCard->account_id,
                    'credit_card_bill_id' => $billId,
                    'transactionable_type' => CreditCard::class,
                    'transactionable_id' => $creditCard->id,
                    'transaction_type' => 'credito',
                    'direction' => $remote['type'] ?? null,
                    'operation_type' => null,
                    'description' => $description,
                    'amount' => $remote['amount'] ?? null,
                    'currency' => $remote['currencyCode'] ?? 'BRL',
                    'category' => $remote['category'] ?? null,
                    'merchant_name' => $merchantName,
                    'merchant_category' => $merchantCategory,
                    'category_slug' => $categorySlug,
                    'status' => $remote['status'] ?? null,
                    'date' => $remote['date'],
                    'metadata' => array_filter([
                        'providerCode' => $remote['providerCode'] ?? null,
                        'paymentData' => $remote['paymentData'] ?? null,
                        'merchant' => $remote['merchant'] ?? null,
                        'creditCardMetadata' => $remote['creditCardMetadata'] ?? null,
                    ], fn ($v) => $v !== null),
                ]
            );

            $count++;
        }

        $this->recalculateOpenBillTotal($creditCard);

        return $count;
    }

    public function recalculateBillAssociations(CreditCard $creditCard): int
    {
        if (! $creditCard->closing_day) {
            return 0;
        }

        $bills = CreditCardBill::query()
            ->where('credit_card_id', $creditCard->id)
            ->where('status', '!=', 'future')
            ->orderBy('due_date')
            ->get();

        $updated = 0;

        foreach ($creditCard->transactions()->get() as $tx) {
            $newBillId = $creditCard->resolveBillIdForDate($tx->date, $bills);

            if ($tx->credit_card_bill_id !== $newBillId) {
                $tx->update(['credit_card_bill_id' => $newBillId]);
                $updated++;
            }
        }

        $this->recalculateOpenBillTotal($creditCard);

        return $updated;
    }

    public function recalculateOpenBillTotal(CreditCard $creditCard): void
    {
        CreditCardBill::query()
            ->where('credit_card_id', $creditCard->id)
            ->where('status', 'future')
            ->delete();

        $openTotal = $creditCard->calculatedOpenBillAmount();

        CreditCardBill::query()
            ->where('credit_card_id', $creditCard->id)
            ->where('status', 'open')
            ->update(['total_amount' => $openTotal]);
    }

    public function syncForInvestment(Investment $investment): int
    {
        if (blank($investment->pluggy_investment_id)) {
            return 0;
        }

        $remotes = $this->client->getInvestmentTransactions($investment->pluggy_investment_id);
        $count = 0;

        foreach ($remotes as $remote) {
            $opType = $remote['type'] ?? null;

            Transaction::updateOrCreate(
                ['pluggy_transaction_id' => $remote['id']],
                [
                    'user_id' => $investment->user_id,
                    'account_id' => $investment->account_id,
                    'transactionable_type' => Investment::class,
                    'transactionable_id' => $investment->id,
                    'transaction_type' => 'investimento',
                    'direction' => $remote['movementType'] ?? null,
                    'operation_type' => $opType,
                    'description' => $remote['description'] ?? trim("{$opType} - {$investment->name}"),
                    'amount' => $remote['amount'] ?? null,
                    'currency' => $investment->currency ?? 'BRL',
                    'category' => $investment->type_label,
                    'status' => null,
                    'quantity' => $remote['quantity'] ?? null,
                    'unit_value' => $remote['value'] ?? null,
                    'date' => $remote['date'],
                    'metadata' => array_filter([
                        'tradeDate' => $remote['tradeDate'] ?? null,
                        'agreedRate' => $remote['agreedRate'] ?? null,
                        'indexerPercentage' => $remote['indexerPercentage'] ?? null,
                        'expenses' => $remote['expenses'] ?? null,
                    ], fn ($v) => $v !== null),
                ]
            );

            $count++;
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function classifyAccountTransaction(array $remote): string
    {
        $paymentMethod = strtoupper((string) ($remote['paymentData']['paymentMethod'] ?? ''));
        $description = (string) ($remote['description'] ?? '');
        $descriptionRaw = (string) ($remote['descriptionRaw'] ?? '');

        if (
            $paymentMethod === 'PIX'
            || stripos($description, 'pix') !== false
            || stripos($descriptionRaw, 'pix') !== false
        ) {
            return 'pix';
        }

        return 'debito';
    }
}
