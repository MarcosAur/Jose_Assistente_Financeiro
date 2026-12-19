<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Tables;

use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class MonthlyPlanEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('due_day')
            ->columns([
                TextColumn::make('name')
                    ->label('Descrição')
                    ->description(fn (MonthlyPlanEntry $record): string => $record->recurring_item_id ? 'Fixo' : 'Avulso')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MonthlyPlanEntry::typeLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        MonthlyPlanEntry::TYPE_INCOME => 'success',
                        default => 'danger',
                    }),
                TextColumn::make('category')
                    ->label('Categoria')
                    ->badge()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('due_day')
                    ->label('Dia')
                    ->formatStateUsing(fn (?int $state): string => $state ? "Dia {$state}" : '—')
                    ->sortable(),
                TextInputColumn::make('amount')
                    ->label('Valor (R$)')
                    ->type('number')
                    ->step('0.01')
                    ->rules(['required', 'numeric', 'min:0'])
                    ->disabled(fn (MonthlyPlanEntry $record): bool => ! $record->isEditable())
                    ->sortable(),
                ToggleColumn::make('is_paid')
                    ->label('Pago'),
                ToggleColumn::make('is_active')
                    ->label('Ativo')
                    ->disabled(fn (MonthlyPlanEntry $record): bool => ! $record->isEditable()),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Todos')
                    ->trueLabel('Ativos')
                    ->falseLabel('Inativos')
                    ->default(true),
                SelectFilter::make('type')
                    ->label('Gasto / Receita')
                    ->options([
                        MonthlyPlanEntry::TYPE_EXPENSE => 'Gasto (Saída)',
                        MonthlyPlanEntry::TYPE_INCOME => 'Receita (Entrada)',
                    ]),
                SelectFilter::make('category')
                    ->label('Categoria')
                    ->options(RecurringItem::categoryOptions()),
                TernaryFilter::make('is_paid')
                    ->label('Status de Pagamento')
                    ->trueLabel('Pago')
                    ->falseLabel('Não Pago'),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (MonthlyPlanEntry $record): bool => $record->isEditable()),
                DeleteAction::make()
                    ->visible(fn (MonthlyPlanEntry $record): bool => $record->isEditable()),
            ]);
    }
}
