<?php

namespace App\Filament\Resources\CreditCardBills\RelationManagers;

use App\Filament\Actions\CategorizeTransactionAction;
use App\Models\Category;
use App\Models\Transaction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'Transações da Fatura';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->recordTitleAttribute('description')
            ->columns([
                TextColumn::make('date')
                    ->label('Data')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Descrição')
                    ->searchable()
                    ->limit(40),
                TextColumn::make('merchant_name')
                    ->label('Estabelecimento')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('merchant_category')
                    ->label('Tipo de Estabelecimento')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, Transaction $record): string => ($record->category_slug || $state) ? Category::translate($record->category_slug ?: $state) : '-')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('direction')
                    ->label('Fluxo')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'CREDIT' => 'Entrada',
                        'DEBIT' => 'Saída',
                        default => '-',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'CREDIT' => 'success',
                        'DEBIT' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('amount')
                    ->label('Valor')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('merchant_category')
                    ->label('Tipo de Estabelecimento')
                    ->options(fn (): array => Transaction::query()
                        ->where('credit_card_bill_id', $this->getOwnerRecord()->getKey())
                        ->whereNotNull('merchant_category')
                        ->distinct()
                        ->orderBy('merchant_category')
                        ->pluck('merchant_category')
                        ->mapWithKeys(fn (string $cat): array => [$cat => Category::translate($cat)])
                        ->all()),
            ])
            ->recordActions([
                CategorizeTransactionAction::make(),
            ]);
    }
}
