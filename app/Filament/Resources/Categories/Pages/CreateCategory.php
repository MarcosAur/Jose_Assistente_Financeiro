<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\CategoryRule;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected function afterCreate(): void
    {
        $rawEstablishments = $this->form->getRawState()['initial_establishments'] ?? [];

        if (! is_array($rawEstablishments) || $rawEstablishments === []) {
            return;
        }

        $totalUpdated = 0;
        $rulesCreated = 0;

        foreach ($rawEstablishments as $term) {
            $pattern = trim((string) $term);

            if ($pattern === '') {
                continue;
            }

            $result = CategoryRule::upsertRuleForCategory(
                (int) auth()->id(),
                $this->record,
                $pattern,
                CategoryRule::MATCH_CONTAINS,
                true,
                true
            );

            if ($result['rule'] !== null) {
                $rulesCreated++;
                $totalUpdated += $result['updated'];
            }
        }

        if ($rulesCreated > 0 && $totalUpdated > 0) {
            Notification::make()
                ->title('Regras aplicadas automaticamente')
                ->body("{$rulesCreated} " . ($rulesCreated === 1 ? 'regra salva' : 'regras salvas') . " e {$totalUpdated} " . ($totalUpdated === 1 ? 'transação existente atualizada.' : 'transações existentes atualizadas.'))
                ->success()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
