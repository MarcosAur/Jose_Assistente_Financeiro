<?php

namespace App\Filament\Resources\CreditCardBills\Tables;

use App\Models\CreditCardBill;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CreditCardBillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('due_date', 'desc')
            ->columns([
                TextColumn::make('due_date')
                    ->label('Vencimento')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('creditCard.name')
                    ->label('Cartão')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => CreditCardBill::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'closed' => 'success',
                        'future' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('total_amount')
                    ->label('Valor Total')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('minimum_payment_amount')
                    ->label('Pagamento Mínimo')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('-'),
                TextColumn::make('transactions_count')
                    ->label('Transações')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('credit_card_id')
                    ->label('Cartão')
                    ->relationship('creditCard', 'name', fn ($query) => $query->where('user_id', auth()->id())),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(CreditCardBill::statusLabels()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
