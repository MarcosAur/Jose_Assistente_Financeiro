<?php

namespace App\Filament\Resources\CreditCards\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CreditCardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome do cartão')
                    ->required()
                    ->maxLength(255),
                TextInput::make('institution')
                    ->label('Instituição / Banco')
                    ->maxLength(255),
                TextInput::make('closing_day')
                    ->label('Dia de fechamento da fatura')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(31)
                    ->helperText('Dia do mês em que a fatura fecha (ex.: 10). Usado para vincular transações pelo período de corte.'),
                TextInput::make('balance')
                    ->label('Fatura / Saldo devedor')
                    ->numeric()
                    ->prefix('R$')
                    ->default(0)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Ativo')
                    ->default(true),
            ]);
    }
}
