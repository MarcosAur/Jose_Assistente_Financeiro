<?php

namespace App\Filament\Resources\Transactions\Tables;

use App\Filament\Actions\CategorizeTransactionAction;
use App\Models\Account;
use App\Models\Category;
use App\Models\CreditCard;
use App\Models\Investment;
use App\Models\Transaction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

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
                    ->formatStateUsing(fn (?string $state, Transaction $record): string => ($record->category_slug || $state) ? Category::translate($record->category_slug ?: $state) : '-')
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
                    ->sortable()
                    ->summarize(
                        Summarizer::make()
                            ->label('Total')
                            ->using(fn (QueryBuilder $query): float => round((float) $query->sum(DB::raw('ABS(amount)')), 2))
                            ->money('BRL', locale: 'pt_BR')
                    ),
            ])
            ->filters([
                Filter::make('uncategorized')
                    ->label('Sem categoria')
                    ->query(fn (Builder $query): Builder => $query->where(
                        fn (Builder $q): Builder => $q->whereNull('merchant_category')->orWhere('merchant_category', '')
                    )),
                SelectFilter::make('account_id')
                    ->label('Conta')
                    ->relationship('account', 'name', fn ($query) => $query->where('user_id', auth()->id())),
                SelectFilter::make('transaction_type')
                    ->label('Tipo')
                    ->options(Transaction::transactionTypeLabels()),
                SelectFilter::make('category_slug')
                    ->label('Categoria')
                    ->searchable()
                    ->options(fn (): array => Category::query()
                        ->orderBy('title')
                        ->pluck('title', 'slug')
                        ->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $slug = $data['value'] ?? null;

                        if (blank($slug)) {
                            return $query;
                        }

                        $category = Category::query()->where('slug', $slug)->first();
                        $legacyNames = $category !== null
                            ? array_values(array_filter([$category->pluggy_name, $category->title]))
                            : [];

                        return $query->where(function (Builder $q) use ($slug, $legacyNames): void {
                            $q->where('category_slug', $slug);

                            if ($legacyNames !== []) {
                                $q->orWhere(function (Builder $legacy) use ($legacyNames): void {
                                    $legacy->whereNull('category_slug')
                                        ->whereIn('merchant_category', $legacyNames);
                                });
                            }
                        });
                    }),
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
            ])
            ->recordActions([
                CategorizeTransactionAction::make(),
            ]);
    }
}
