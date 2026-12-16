<?php

namespace App\Filament\Resources\CategoryBudgets\Pages;

use App\Filament\Resources\CategoryBudgets\CategoryBudgetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategoryBudget extends CreateRecord
{
    protected static string $resource = CategoryBudgetResource::class;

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
