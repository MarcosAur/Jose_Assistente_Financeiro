<?php

namespace App\Filament\Resources\CreditCardBills\Pages;

use App\Actions\CheckCategoryBudgetAlerts;
use App\Actions\SyncPluggyBills;
use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\CreditCardBills\CreditCardBillResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListCreditCardBills extends ListRecords
{
    protected static string $resource = CreditCardBillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncBills')
                ->label('Sincronizar Faturas')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (SyncPluggyBills $billSyncer, SyncPluggyTransactions $transactionSyncer): void {
                    $user = auth()->user();

                    if ($user->creditCards()->whereNotNull('pluggy_account_id')->doesntExist()) {
                        Notification::make()
                            ->title('Nenhum cartão conectado')
                            ->body('Conecte um Item Pluggy e sincronize suas contas antes de buscar as faturas.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $billsCount = $billSyncer->syncForUser($user);
                        $txCount = $transactionSyncer->syncForUser($user);

                        Notification::make()
                            ->title('Faturas sincronizadas')
                            ->body("{$billsCount} faturas e {$txCount} transações atualizadas.")
                            ->success()
                            ->send();

                        app(CheckCategoryBudgetAlerts::class)->sendNotifications($user);
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Erro ao sincronizar faturas')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
