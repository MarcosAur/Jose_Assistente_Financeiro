<?php

namespace App\Filament\Resources\AiAnalyses\Pages;

use App\Filament\Resources\AiAnalyses\AiAnalysisResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewAiAnalysis extends ViewRecord
{
    protected static string $resource = AiAnalysisResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Sugestão Financeira — '.$this->record->target_month_label;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newAnalysis')
                ->label('Nova Análise')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('primary')
                ->url(fn (): string => AiAnalysisResource::getUrl('create')),
            Action::make('backToList')
                ->label('Histórico')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => AiAnalysisResource::getUrl('index')),
            DeleteAction::make(),
        ];
    }
}
