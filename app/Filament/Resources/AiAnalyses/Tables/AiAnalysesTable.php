<?php

namespace App\Filament\Resources\AiAnalyses\Tables;

use App\Models\AiAnalysis;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AiAnalysesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('target_month')
                    ->label('Mês Alvo')
                    ->formatStateUsing(fn (string $state, AiAnalysis $record): string => $record->target_month_label)
                    ->sortable(),
                TextColumn::make('history_months')
                    ->label('Histórico')
                    ->formatStateUsing(fn (int $state): string => "{$state} ".($state === 1 ? 'mês' : 'meses'))
                    ->sortable(),
                TextColumn::make('focus_mode')
                    ->label('Foco')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => AiAnalysis::focusModeLabels()[$state] ?? $state)
                    ->color('info'),
                TextColumn::make('savings_goal')
                    ->label('Meta')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('-'),
                TextColumn::make('model')
                    ->label('Modelo')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Gerada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver Sugestão'),
                DeleteAction::make(),
            ]);
    }
}
