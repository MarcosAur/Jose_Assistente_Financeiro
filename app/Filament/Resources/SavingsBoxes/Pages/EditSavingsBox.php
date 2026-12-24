<?php

namespace App\Filament\Resources\SavingsBoxes\Pages;

use App\Filament\Resources\SavingsBoxes\SavingsBoxResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSavingsBox extends EditRecord
{
    protected static string $resource = SavingsBoxResource::class;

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
