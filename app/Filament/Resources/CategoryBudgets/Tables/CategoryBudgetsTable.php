<?php

namespace App\Filament\Resources\CategoryBudgets\Tables;

use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CreditCard;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                    ->label('Valor da Cota')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('spent')
                    ->label('Gasto no Cartão')
                    ->state(fn (CategoryBudget $record, ListCategoryBudgets $livewire): float => $record->spentInBillScope(
                        $livewire->getBillScope(),
                        $livewire->getCreditCardId()
                    ))
                    ->money('BRL', locale: 'pt_BR'),
                TextColumn::make('remaining')
                    ->label('Ainda Posso Gastar')
                    ->state(fn (CategoryBudget $record, ListCategoryBudgets $livewire): float => $record->remainingAmount(
                        $livewire->getBillScope(),
                        $livewire->getCreditCardId()
                    ))
                    ->money('BRL', locale: 'pt_BR')
                    ->color(fn (CategoryBudget $record, ListCategoryBudgets $livewire): string => $record->remainingAmount(
                        $livewire->getBillScope(),
                        $livewire->getCreditCardId()
                    ) >= 0 ? 'success' : 'danger'),
                TextColumn::make('usage')
                    ->label('Uso')
                    ->state(fn (CategoryBudget $record, ListCategoryBudgets $livewire): string => number_format(
                        $record->usagePercentage($livewire->getBillScope(), $livewire->getCreditCardId()),
                        1,
                        ',',
                        '.'
                    ).'%'),
                TextColumn::make('alert_threshold')
                    ->label('Aviso')
                    ->badge()
                    ->state(fn (CategoryBudget $record): string => $record->notify_on_threshold && $record->alert_threshold !== null
                        ? "{$record->alert_threshold}%"
                        : 'Desativado')
                    ->color(fn (CategoryBudget $record): string => $record->notify_on_threshold ? 'info' : 'gray'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(function (CategoryBudget $record, ListCategoryBudgets $livewire): string {
                        $status = $record->statusForScope($livewire->getBillScope(), $livewire->getCreditCardId());

                        return CategoryBudget::statusLabels()[$status] ?? 'Dentro da cota';
                    })
                    ->color(fn (CategoryBudget $record, ListCategoryBudgets $livewire): string => match ($record->statusForScope(
                        $livewire->getBillScope(),
                        $livewire->getCreditCardId()
                    )) {
                        'exceeded' => 'danger',
                        'warning' => 'warning',
                        default => 'success',
                    }),
                ToggleColumn::make('is_active')
                    ->label('Ativa'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Todas')
                    ->trueLabel('Ativas')
                    ->falseLabel('Inativas')
                    ->default(true),
                SelectFilter::make('bill_scope')
                    ->label('Fatura')
                    ->options(fn (): array => CategoryBudget::availableBillScopes((int) auth()->id()))
                    ->default('open')
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('credit_card_id')
                    ->label('Cartão de Crédito')
                    ->placeholder('Todos os cartões')
                    ->options(fn (): array => CreditCard::query()
                        ->where('user_id', auth()->id())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query): Builder => $query),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
