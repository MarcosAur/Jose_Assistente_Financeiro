<?php

namespace App\Filament\Resources\AiAnalyses\Pages;

use App\Actions\GenerateFinancialAdvice;
use App\Filament\Pages\OpenRouterSettings;
use App\Filament\Resources\AiAnalyses\AiAnalysisResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateAiAnalysis extends CreateRecord
{
    protected static string $resource = AiAnalysisResource::class;

    protected static bool $canCreateAnother = false;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('configureOpenRouter')
                ->label('Configurar OpenRouter')
                ->icon(Heroicon::OutlinedCpuChip)
                ->color('gray')
                ->url(fn (): string => OpenRouterSettings::getUrl()),
        ];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Gerar Sugestão com IA')
            ->icon(Heroicon::OutlinedSparkles);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(GenerateFinancialAdvice::class)->generate(auth()->user(), $data);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Não foi possível gerar a análise')
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
