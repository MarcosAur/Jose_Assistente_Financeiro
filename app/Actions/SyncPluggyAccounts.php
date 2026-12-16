<?php

namespace App\Actions;

use App\Models\Account;
use App\Models\CreditCard;
use App\Models\PluggyItem;
use App\Models\User;
use App\Services\Pluggy\PluggyClient;

class SyncPluggyAccounts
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
        $remoteAccounts = $this->client->getAccounts($item->pluggy_item_id);
        $count = 0;
        $creditRemotes = [];

        foreach ($remoteAccounts as $remote) {
            if (($remote['type'] ?? null) === 'CREDIT') {
                $creditRemotes[] = $remote;
                continue;
            }

            $existingAccount = Account::where('pluggy_account_id', $remote['id'])->first();

            Account::updateOrCreate(
                ['pluggy_account_id' => $remote['id']],
                [
                    'user_id' => $item->user_id,
                    'pluggy_item_id' => $item->id,
                    'name' => $existingAccount?->name ?? $remote['name'] ?? $remote['marketingName'] ?? 'Conta Pluggy',
                    'institution' => $item->connector_name ?? ($remote['bankData']['transferNumber'] ?? null),
                    'type' => $this->mapType($remote['subtype'] ?? null),
                    'balance' => $remote['balance'] ?? 0,
                    'currency' => $remote['currencyCode'] ?? 'BRL',
                    'is_active' => true,
                ]
            );

            $count++;
        }

        $linkedAccountId = Account::query()
            ->where('pluggy_item_id', $item->id)
            ->value('id');

        foreach ($creditRemotes as $remote) {
            CreditCard::updateOrCreate(
                ['pluggy_account_id' => $remote['id']],
                [
                    'user_id' => $item->user_id,
                    'pluggy_item_id' => $item->id,
                    'account_id' => $linkedAccountId,
                    'name' => $remote['name'] ?? $remote['marketingName'] ?? 'Cartão de Crédito',
                    'institution' => $item->connector_name ?? null,
                    'balance' => $remote['balance'] ?? 0,
                    'currency' => $remote['currencyCode'] ?? 'BRL',
                    'is_active' => true,
                ]
            );

            $count++;
        }

        $item->update(['last_synced_at' => now()]);

        return $count;
    }

    private function mapType(?string $subtype): string
    {
        return match ($subtype) {
            'SAVINGS_ACCOUNT' => 'savings',
            'INVESTMENT' => 'investment',
            default => 'checking',
        };
    }
}
