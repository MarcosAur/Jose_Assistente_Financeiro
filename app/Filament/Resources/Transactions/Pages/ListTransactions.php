<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Actions\CheckCategoryBudgetAlerts;
use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\Transactions\TransactionResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncTransactions')
                ->label('Sincronizar Transações')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (SyncPluggyTransactions $syncer): void {
                    $user = auth()->user();

                    if ($user->pluggyItems()->doesntExist()) {
                        Notification::make()
                            ->title('Nenhum banco conectado')
                            ->body('Conecte um Item Pluggy na tela de Contas antes de sincronizar.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $count = $syncer->syncForUser($user);

                        Notification::make()
                            ->title('Transações sincronizadas')
                            ->body("{$count} ".($count === 1 ? 'transação atualizada.' : 'transações atualizadas.'))
                            ->success()
                            ->send();

                        app(CheckCategoryBudgetAlerts::class)->sendNotifications($user);
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Erro ao sincronizar transações')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
