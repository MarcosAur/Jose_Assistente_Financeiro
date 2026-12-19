<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Schemas;

use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class MonthlyPlanEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        $isLocked = fn (?MonthlyPlanEntry $record): bool => $record !== null && ! $record->isEditable();

        return $schema
            ->components([
                Select::make('reference_month')
                    ->label('Mês de Referência')
                    ->options(fn (?MonthlyPlanEntry $record): array => $record !== null && ! $record->isEditable()
                        ? [$record->reference_month => MonthlyPlanEntry::monthLabel($record->reference_month)]
                        : MonthlyPlanEntry::editableMonths())
                    ->default(fn (): string => now()->addMonthNoOverflow()->format('Y-m'))
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->required(),
                Select::make('type')
                    ->label('Tipo')
                    ->options(MonthlyPlanEntry::typeLabels())
                    ->default(MonthlyPlanEntry::TYPE_EXPENSE)
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->required(),
                Select::make('recurring_item_id')
                    ->label('Item Fixo (opcional)')
                    ->options(fn (): array => RecurringItem::query()
                        ->where('user_id', auth()->id())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($state === null) {
                            return;
                        }

                        $item = RecurringItem::query()
                            ->where('user_id', auth()->id())
                            ->find($state);

                        if ($item === null) {
                            return;
                        }

                        $set('name', $item->name);
                        $set('type', $item->type);
                        $set('category', $item->category);
                        $set('due_day', $item->due_day);
                        $set('amount', (float) $item->default_amount);
                    }),
                TextInput::make('name')
                    ->label('Descrição')
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->required()
                    ->maxLength(255),
                Select::make('category')
                    ->label('Categoria')
                    ->options(RecurringItem::categoryOptions())
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->searchable(),
                TextInput::make('due_day')
                    ->label('Dia')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(31)
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record)),
                TextInput::make('amount')
                    ->label('Valor')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0)
                    ->default(0)
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->required(),
                Toggle::make('is_paid')
                    ->label('Pago / Recebido')
                    ->default(false),
                Toggle::make('is_active')
                    ->label('Ativo')
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->default(true),
                Textarea::make('notes')
                    ->label('Observações')
                    ->disabled($isLocked)
                    ->dehydrated(fn (?MonthlyPlanEntry $record): bool => ! $isLocked($record))
                    ->columnSpanFull(),
            ]);
    }
}
