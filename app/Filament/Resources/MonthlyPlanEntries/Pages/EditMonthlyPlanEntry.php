<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Pages;

use App\Filament\Resources\MonthlyPlanEntries\MonthlyPlanEntryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMonthlyPlanEntry extends EditRecord
{
    protected static string $resource = MonthlyPlanEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (): bool => $this->getRecord()->isEditable()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
