<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Pages;

use App\Filament\Resources\MonthlyPlanEntries\MonthlyPlanEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMonthlyPlanEntry extends CreateRecord
{
    protected static string $resource = MonthlyPlanEntryResource::class;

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
