<?php

namespace App\Filament\Resources\RecurringItems\Pages;

use App\Filament\Resources\RecurringItems\RecurringItemResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRecurringItem extends CreateRecord
{
    protected static string $resource = RecurringItemResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
