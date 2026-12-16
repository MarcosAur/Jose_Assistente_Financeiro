<?php

namespace App\Filament\Resources\Investments\Pages;

use App\Actions\SyncPluggyInvestments;
use App\Filament\Resources\Investments\InvestmentResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListInvestments extends ListRecords
{
    protected static string $resource = InvestmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncInvestments')
                ->label('Sincronizar Investimentos')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (SyncPluggyInvestments $syncer): void {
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
                            ->title('Investimentos sincronizados')
                            ->body("{$count} " . ($count === 1 ? 'investimento atualizado.' : 'investimentos atualizados.'))
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Erro ao sincronizar investimentos')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
