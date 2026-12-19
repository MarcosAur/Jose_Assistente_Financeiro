<?php

namespace App\Filament\Resources\RecurringItems\Pages;

use App\Filament\Resources\RecurringItems\RecurringItemResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRecurringItem extends EditRecord
{
    protected static string $resource = RecurringItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
