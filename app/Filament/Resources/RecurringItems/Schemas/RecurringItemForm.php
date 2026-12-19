<?php

namespace App\Filament\Resources\RecurringItems\Schemas;

use App\Models\CreditCard;
use App\Models\RecurringItem;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class RecurringItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('type')
                    ->label('Tipo')
                    ->options(RecurringItem::typeLabels())
                    ->default(RecurringItem::TYPE_EXPENSE)
                    ->live()
                    ->required(),
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                Select::make('category')
                    ->label('Categoria')
                    ->options(RecurringItem::categoryOptions())
                    ->searchable(),
                TextInput::make('default_amount')
                    ->label('Valor padrão')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                TextInput::make('due_day')
                    ->label('Dia previsto')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(31),
                Select::make('credit_card_id')
                    ->label('Cartão de Crédito (opcional)')
                    ->options(fn (): array => CreditCard::query()
                        ->where('user_id', auth()->id())
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->visible(fn (Get $get): bool => $get('type') === RecurringItem::TYPE_EXPENSE),
                TextInput::make('sort_order')
                    ->label('Ordem')
                    ->numeric()
                    ->integer()
                    ->default(0),
                Toggle::make('is_active')
                    ->label('Ativo')
                    ->default(true),
                Textarea::make('notes')
                    ->label('Observações')
                    ->columnSpanFull(),
            ]);
    }
}
