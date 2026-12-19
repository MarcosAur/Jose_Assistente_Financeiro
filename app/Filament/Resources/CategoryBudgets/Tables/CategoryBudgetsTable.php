<?php

namespace App\Filament\Resources\CategoryBudgets\Tables;

use App\Models\Category;
use App\Models\CategoryBudget;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CategoryBudgetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('category')
            ->columns([
                TextColumn::make('category')
                    ->label('Categoria')
                    ->formatStateUsing(fn (string $state): string => Category::translate($state))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('monthly_limit')
                    ->label('Cota Mensal')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('spent')
                    ->label('Gasto no Mês')
                    ->state(fn (CategoryBudget $record): float => $record->spentInMonth())
                    ->money('BRL', locale: 'pt_BR'),
                TextColumn::make('remaining')
                    ->label('Restante')
                    ->state(fn (CategoryBudget $record): float => $record->remainingAmount())
                    ->money('BRL', locale: 'pt_BR')
                    ->color(fn (CategoryBudget $record): string => $record->remainingAmount() >= 0 ? 'success' : 'danger'),
                TextColumn::make('usage')
                    ->label('Uso')
                    ->state(fn (CategoryBudget $record): string => number_format($record->usagePercentage(), 1, ',', '.') . '%'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (CategoryBudget $record): string => CategoryBudget::statusLabels()[$record->statusForMonth()] ?? 'Dentro da cota')
                    ->color(fn (CategoryBudget $record): string => match ($record->statusForMonth()) {
                        'exceeded' => 'danger',
                        'warning' => 'warning',
                        default => 'success',
                    }),
                IconColumn::make('is_active')
                    ->label('Ativa')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Todas')
                    ->trueLabel('Ativas')
                    ->falseLabel('Inativas')
                    ->default(true),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
