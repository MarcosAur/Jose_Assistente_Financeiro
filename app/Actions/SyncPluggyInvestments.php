<?php

namespace App\Actions;

use App\Models\Account;
use App\Models\Investment;
use App\Models\PluggyItem;
use App\Models\User;
use App\Services\Pluggy\PluggyClient;

class SyncPluggyInvestments
{
    public function __construct(private PluggyClient $client)
    {
    }

    public function syncForUser(User $user): int
    {
        $syncedCount = 0;

        foreach ($user->pluggyItems as $item) {
            $syncedCount += $this->syncItem($item);
        }

        return $syncedCount;
    }

    public function syncItem(PluggyItem $item): int
    {
        $remoteInvestments = $this->client->getInvestments($item->pluggy_item_id);

        $linkedAccountId = Account::query()
            ->where('pluggy_item_id', $item->id)
            ->orderBy('id')
            ->value('id');

        $count = 0;

        foreach ($remoteInvestments as $remote) {
            if (($remote['status'] ?? null) === 'TOTAL_WITHDRAWAL') {
                continue;
            }

            Investment::updateOrCreate(
                ['pluggy_investment_id' => $remote['id']],
                [
                    'user_id' => $item->user_id,
                    'account_id' => $linkedAccountId,
                    'pluggy_item_id' => $item->id,
                    'name' => $remote['name'] ?? 'Investimento',
                    'code' => $remote['code'] ?? null,
                    'isin' => $remote['isin'] ?? null,
                    'type' => $remote['type'] ?? null,
                    'subtype' => $remote['subtype'] ?? null,
                    'status' => $remote['status'] ?? 'ACTIVE',
                    'balance' => $remote['balance'] ?? 0,
                    'amount' => $remote['amount'] ?? null,
                    'amount_original' => $remote['amountOriginal'] ?? null,
                    'amount_profit' => $remote['amountProfit'] ?? null,
                    'amount_withdrawal' => $remote['amountWithdrawal'] ?? null,
                    'quantity' => $remote['quantity'] ?? null,
                    'value' => $remote['value'] ?? null,
                    'taxes' => $remote['taxes'] ?? null,
                    'taxes2' => $remote['taxes2'] ?? null,
                    'annual_rate' => $remote['annualRate'] ?? null,
                    'last_month_rate' => $remote['lastMonthRate'] ?? null,
                    'last_twelve_months_rate' => $remote['lastTwelveMonthsRate'] ?? null,
                    'currency' => $remote['currencyCode'] ?? 'BRL',
                    'date' => $remote['date'] ?? null,
                ]
            );

            $count++;
        }

        return $count;
    }
}
