<?php

namespace App\Filament\Resources\SavingsBoxes\Pages;

use App\Filament\Resources\SavingsBoxes\SavingsBoxResource;
use App\Filament\Resources\SavingsBoxes\Widgets\SavingsBoxDistributionChart;
use App\Filament\Resources\SavingsBoxes\Widgets\SavingsBoxStatsWidget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSavingsBoxes extends ListRecords
{
    protected static string $resource = SavingsBoxResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            SavingsBoxStatsWidget::class,
            SavingsBoxDistributionChart::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nova Caixa'),
        ];
    }
}
