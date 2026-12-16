<?php

namespace App\Filament\Resources\Investments\Schemas;

use App\Models\Investment;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class InvestmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Classe')
                    ->options(Investment::typeLabels()),
                TextInput::make('code')
                    ->label('Código / CNPJ')
                    ->maxLength(255),
                TextInput::make('balance')
                    ->label('Saldo líquido')
                    ->numeric()
                    ->prefix('R$')
                    ->required(),
                TextInput::make('amount_original')
                    ->label('Valor investido')
                    ->numeric()
                    ->prefix('R$'),
                TextInput::make('amount_profit')
                    ->label('Lucro / Prejuízo')
                    ->numeric()
                    ->prefix('R$'),
            ]);
    }
}
