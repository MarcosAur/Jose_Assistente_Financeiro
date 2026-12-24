<?php

namespace App\Filament\Resources\SavingsBoxes\Schemas;

use App\Models\SavingsBox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SavingsBoxForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome da Caixa')
                    ->placeholder('Ex: Reserva de Emergência, Viagem, Carro')
                    ->required()
                    ->maxLength(255),
                TextInput::make('priority')
                    ->label('Prioridade')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(fn (): int => (int) SavingsBox::query()
                        ->where('user_id', auth()->id())
                        ->max('priority') + 1)
                    ->helperText('Quanto menor o número, maior a prioridade (1 = mais prioritária).')
                    ->required(),
                TextInput::make('initial_balance')
                    ->label('Valor inicial (opcional)')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0)
                    ->default(0)
                    ->visibleOn('create')
                    ->helperText('Se informado, será registrado automaticamente como primeiro depósito.'),
                TextInput::make('target_amount')
                    ->label('Meta da caixa (opcional)')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0.01)
                    ->nullable(),
                Toggle::make('is_active')
                    ->label('Ativa')
                    ->default(true),
                Textarea::make('notes')
                    ->label('Observações')
                    ->columnSpanFull(),
            ]);
    }
}
