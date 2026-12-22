<?php

namespace App\Filament\Resources\AiAnalyses\Pages;

use App\Filament\Pages\OpenRouterSettings;
use App\Filament\Resources\AiAnalyses\AiAnalysisResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListAiAnalyses extends ListRecords
{
    protected static string $resource = AiAnalysisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openRouterSettings')
                ->label('Conexão OpenRouter')
                ->icon(Heroicon::OutlinedCpuChip)
                ->color('gray')
                ->url(fn (): string => OpenRouterSettings::getUrl()),
            CreateAction::make()
                ->label('Nova Análise com IA')
                ->icon(Heroicon::OutlinedSparkles),
        ];
    }
}
