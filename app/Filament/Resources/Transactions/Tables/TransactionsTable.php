<?php

namespace App\Filament\Resources\Transactions\Tables;

use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Investment;
use App\Models\Transaction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')
                    ->label('Data')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('account.name')
                    ->label('Conta')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('transaction_type')
                    ->label('Tipo')
                    ->formatStateUsing(fn (string $state): string => Transaction::transactionTypeLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'credito' => 'warning',
                        'pix' => 'info',
                        'investimento' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('transactionable_type')
                    ->label('Origem')
                    ->formatStateUsing(fn (string $state, Transaction $record): string => match ($state) {
                        Account::class => 'Conta',
                        CreditCard::class => 'Cartão: ' . ($record->transactionable?->name ?? ''),
                        Investment::class => 'Investimento: ' . ($record->transactionable?->name ?? ''),
                        default => class_basename($state),
                    }),
                TextColumn::make('description')
                    ->label('Descrição')
                    ->searchable()
                    ->limit(45),
                TextColumn::make('merchant_category')
                    ->label('Estabelecimento / Categoria')
                    ->badge()
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('creditCardBill.due_date')
                    ->label('Fatura')
                    ->date('m/Y')
                    ->placeholder('-'),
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
                SelectFilter::make('account_id')
                    ->label('Conta')
                    ->relationship('account', 'name', fn ($query) => $query->where('user_id', auth()->id())),
                SelectFilter::make('transaction_type')
                    ->label('Tipo')
                    ->options(Transaction::transactionTypeLabels()),
                SelectFilter::make('merchant_category')
                    ->label('Estabelecimento / Categoria')
                    ->options(fn (): array => Transaction::query()
                        ->where('user_id', auth()->id())
                        ->whereNotNull('merchant_category')
                        ->distinct()
                        ->orderBy('merchant_category')
                        ->pluck('merchant_category', 'merchant_category')
                        ->all()),
                SelectFilter::make('direction')
                    ->label('Fluxo')
                    ->options([
                        'CREDIT' => 'Entrada',
                        'DEBIT' => 'Saída',
                    ]),
                Filter::make('date')
                    ->label('Período')
                    ->form([
                        DatePicker::make('date_from')
                            ->label('Data inicial'),
                        DatePicker::make('date_until')
                            ->label('Data final'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['date_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('date', '>=', $date),
                            )
                            ->when(
                                $data['date_until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('date', '<=', $date),
                            );
                    }),
            ]);
    }
}
