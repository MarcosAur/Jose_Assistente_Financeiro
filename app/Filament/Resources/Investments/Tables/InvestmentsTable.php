<?php

namespace App\Filament\Resources\Investments\Tables;

use App\Models\Investment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InvestmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('balance', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Ativo')
                    ->limit(25)
                    ->tooltip(fn (Investment $record): string => $record->name)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('account.institution')
                    ->label('Instituição')
                    ->placeholder('-'),
                TextColumn::make('type')
                    ->label('Classe')
                    ->formatStateUsing(fn (?string $state): string => Investment::typeLabels()[$state] ?? ($state ?? '-'))
                    ->badge(),
                TextColumn::make('balance')
                    ->label('Saldo atual')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('amount_original')
                    ->label('Investido')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('-'),
                TextColumn::make('amount_profit')
                    ->label('Lucro / Prejuízo')
                    ->money('BRL', locale: 'pt_BR')
                    ->color(fn ($state): string => (float) $state >= 0 ? 'success' : 'danger')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'ACTIVE' => 'Ativo',
                        'PENDING' => 'Pendente',
                        'TOTAL_WITHDRAWAL' => 'Resgatado',
                        default => $state ?? '-',
                    })
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Classe')
                    ->options(Investment::typeLabels()),
                SelectFilter::make('status')
                    ->label('Status')
                    ->default('ACTIVE')
                    ->options([
                        'ACTIVE' => 'Ativo',
                        'PENDING' => 'Pendente',
                        'TOTAL_WITHDRAWAL' => 'Resgatado',
                    ]),
            ]);
    }
}
