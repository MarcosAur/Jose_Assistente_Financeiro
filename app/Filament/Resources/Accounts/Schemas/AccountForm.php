<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Models\Account;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Instituição')
                    ->required()
                    ->maxLength(255),
                TextInput::make('institution')
                    ->label('Nome')
                    ->maxLength(255),
                Select::make('type')
                    ->label('Tipo')
                    ->options(Account::typeLabels())
                    ->default('checking')
                    ->required(),
                TextInput::make('balance')
                    ->label('Saldo')
                    ->numeric()
                    ->prefix('R$')
                    ->default(0)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Conta ativa')
                    ->default(true),
            ]);
    }
}
