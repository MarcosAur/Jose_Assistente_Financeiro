<?php

namespace App\Filament\Resources\CategoryBudgets\Pages;

use App\Filament\Resources\CategoryBudgets\CategoryBudgetResource;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetStatsWidget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCategoryBudgets extends ListRecords
{
    protected static string $resource = CategoryBudgetResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            CategoryBudgetStatsWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
