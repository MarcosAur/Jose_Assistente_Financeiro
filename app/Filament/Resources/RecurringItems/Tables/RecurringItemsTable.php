<?php

namespace App\Filament\Resources\RecurringItems\Tables;

use App\Models\RecurringItem;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class RecurringItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => RecurringItem::typeLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        RecurringItem::TYPE_INCOME => 'success',
                        default => 'danger',
                    }),
                TextColumn::make('category')
                    ->label('Categoria')
                    ->badge()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('default_amount')
                    ->label('Valor Padrão')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('due_day')
                    ->label('Dia')
                    ->formatStateUsing(fn (?int $state): string => $state ? "Dia {$state}" : '—')
                    ->sortable(),
                TextColumn::make('creditCard.name')
                    ->label('Cartão')
                    ->placeholder('—'),
                ToggleColumn::make('is_active')
                    ->label('Ativo'),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Categoria')
                    ->options(RecurringItem::categoryOptions()),
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Todos')
                    ->trueLabel('Ativos')
                    ->falseLabel('Inativos')
                    ->default(true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
