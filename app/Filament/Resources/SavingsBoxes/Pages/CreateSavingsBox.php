<?php

namespace App\Filament\Resources\SavingsBoxes\Pages;

use App\Filament\Resources\SavingsBoxes\SavingsBoxResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSavingsBox extends CreateRecord
{
    protected static string $resource = SavingsBoxResource::class;

    protected float $initialBalance = 0.0;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->initialBalance = round((float) ($data['initial_balance'] ?? 0), 2);
        unset($data['initial_balance']);

        $data['user_id'] = auth()->id();
        $data['balance'] = 0;

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->initialBalance > 0) {
            $this->record->deposit($this->initialBalance, 'Saldo inicial');
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
