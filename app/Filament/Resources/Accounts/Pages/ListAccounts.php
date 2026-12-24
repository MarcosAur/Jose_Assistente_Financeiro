<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Actions\CheckCategoryBudgetAlerts;
use App\Actions\SyncPluggyAccounts;
use App\Actions\SyncPluggyBills;
use App\Actions\SyncPluggyInvestments;
use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\Accounts\AccountResource;
use App\Models\PluggyItem;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListAccounts extends ListRecords
{
    protected static string $resource = AccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connectItem')
                ->label('Conectar Item Pluggy')
                ->icon(Heroicon::OutlinedLink)
                ->color('gray')
                ->form([
                    TextInput::make('pluggy_item_id')
                        ->label('ID do Item (Pluggy)')
                        ->helperText('Informe o itemId retornado pelo Pluggy Connect.')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('connector_name')
                        ->label('Nome do banco (opcional)')
                        ->maxLength(255),
                ])
                ->action(function (array $data, SyncPluggyAccounts $syncer): void {
                    $user = auth()->user();

                    $item = PluggyItem::updateOrCreate(
                        ['pluggy_item_id' => $data['pluggy_item_id']],
                        [
                            'user_id' => $user->id,
                            'connector_name' => $data['connector_name'] ?? null,
                        ]
                    );

                    try {
                        $count = $syncer->syncItem($item);

                        Notification::make()
                            ->title('Item conectado e sincronizado')
                            ->body("{$count} ".($count === 1 ? 'conta sincronizada.' : 'contas sincronizadas.'))
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Item salvo, mas falhou ao sincronizar')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('sync')
                ->label('Sincronizar com Pluggy')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (
                    SyncPluggyAccounts $accountSyncer,
                    SyncPluggyBills $billSyncer,
                    SyncPluggyInvestments $investmentSyncer,
                    SyncPluggyTransactions $transactionSyncer
                ): void {
                    if (blank(config('services.pluggy.client_id')) || blank(config('services.pluggy.client_secret'))) {
                        Notification::make()
                            ->title('Credenciais do Pluggy não configuradas')
                            ->body('Configure PLUGGY_CLIENT_ID e PLUGGY_CLIENT_SECRET no arquivo .env para sincronizar suas contas.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $user = auth()->user();

                    if ($user->pluggyItems()->doesntExist()) {
                        Notification::make()
                            ->title('Nenhum banco conectado')
                            ->body('Clique em "Conectar Item Pluggy" para vincular um item antes de sincronizar.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $accountsCount = $accountSyncer->syncForUser($user);
                        $billsCount = 0;
                        $investmentsCount = 0;
                        $transactionsCount = 0;
                        $warnings = [];

                        try {
                            $billsCount = $billSyncer->syncForUser($user);
                        } catch (Throwable $e) {
                            $warnings[] = 'Faturas: '.$e->getMessage();
                        }

                        try {
                            $investmentsCount = $investmentSyncer->syncForUser($user);
                        } catch (Throwable $e) {
                            $warnings[] = 'Investimentos: '.$e->getMessage();
                        }

                        try {
                            $transactionsCount = $transactionSyncer->syncForUser($user);
                        } catch (Throwable $e) {
                            $warnings[] = 'Transações: '.$e->getMessage();
                        }

                        $body = "{$accountsCount} contas/cartões, {$billsCount} faturas, {$investmentsCount} investimentos e {$transactionsCount} transações atualizadas.";
                        if ($warnings !== []) {
                            $body .= ' Avisos: '.implode(' | ', $warnings);
                        }

                        Notification::make()
                            ->title('Sincronização concluída')
                            ->body($body)
                            ->success()
                            ->send();

                        if ($transactionsCount > 0 || $billsCount > 0) {
                            app(CheckCategoryBudgetAlerts::class)->sendNotifications($user);
                        }
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Erro na sincronização')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
