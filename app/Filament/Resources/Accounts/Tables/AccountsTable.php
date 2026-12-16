<?php

namespace App\Filament\Resources\Accounts\Tables;

use App\Models\Account;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Instituição')
                    ->limit(25)
                    ->tooltip(fn (Account $record): string => $record->name)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('institution')
                    ->label('Nome')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->formatStateUsing(fn (string $state): string => Account::typeLabels()[$state] ?? $state)
                    ->badge(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Ativa')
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
