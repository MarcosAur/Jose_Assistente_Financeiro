<?php

namespace App\Filament\Resources\CreditCards\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CreditCardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Cartão')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('institution')
                    ->label('Instituição')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('closing_day')
                    ->label('Fechamento')
                    ->formatStateUsing(fn (?int $state): string => $state ? "Dia {$state}" : '-')
                    ->placeholder('-'),
                TextColumn::make('account.name')
                    ->label('Conta associada')
                    ->placeholder('-'),
                TextColumn::make('balance')
                    ->label('Total em aberto')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Ativo')
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
