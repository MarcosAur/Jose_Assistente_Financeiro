<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\Category;
use App\Models\CategoryBudget;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')
                    ->label('Categoria')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('origin')
                    ->label('Origem')
                    ->badge()
                    ->state(fn (Category $record): string => $record->isCustom() ? 'Personalizada' : 'Pluggy')
                    ->color(fn (Category $record): string => $record->isCustom() ? 'info' : 'gray'),
                TextColumn::make('user_rules_count')
                    ->label('Regras')
                    ->badge()
                    ->color(fn ($state): string => ((int) $state) > 0 ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('spent_in_month')
                    ->label('Gasto no Mês')
                    ->state(fn (Category $record, ListCategories $livewire): float => $livewire->getMonthlySpending()[$record->slug]['total'] ?? 0.0)
                    ->money('BRL', locale: 'pt_BR')
                    ->description(function (Category $record, ListCategories $livewire): ?string {
                        $count = $livewire->getMonthlySpending()[$record->slug]['count'] ?? 0;

                        if ($count === 0) {
                            return null;
                        }

                        return $count === 1 ? '1 compra' : "{$count} compras";
                    }),
                TextColumn::make('pluggy_name')
                    ->label('Nome original')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('with_spending')
                    ->label('Apenas com gastos no mês')
                    ->query(function (Builder $query, ListCategories $livewire): Builder {
                        $slugs = array_keys(array_filter(
                            $livewire->getMonthlySpending(),
                            fn (array $data): bool => $data['total'] > 0
                        ));

                        if ($slugs === []) {
                            return $query->whereRaw('1 = 0');
                        }

                        return $query->whereIn('slug', $slugs);
                    }),
                Filter::make('custom_only')
                    ->label('Apenas personalizadas')
                    ->query(fn (Builder $query): Builder => $query->whereNull('pluggy_name')),
                Filter::make('without_budget')
                    ->label('Sem cota')
                    ->query(function (Builder $query): Builder {
                        $identifiers = CategoryBudget::activeBudgetCategoryIdentifiers((int) auth()->id());
                        $slugs = array_keys($identifiers['slugs']);
                        $names = array_keys($identifiers['names']);

                        if ($slugs !== []) {
                            $query->whereNotIn('slug', $slugs);
                        }

                        if ($names !== []) {
                            $query->where(fn (Builder $q): Builder => $q->whereNull('pluggy_name')->orWhereNotIn('pluggy_name', $names))
                                ->whereNotIn('title', $names);
                        }

                        return $query;
                    }),
            ])
            ->recordActions([
                Action::make('viewTransactions')
                    ->label('Ver compras')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('gray')
                    ->url(function (Category $record, ListCategories $livewire): string {
                        $month = $livewire->getSelectedMonthCarbon();

                        return TransactionResource::getUrl('index', [
                            'filters' => [
                                'category_slug' => ['value' => $record->slug],
                                'date' => [
                                    'date_from' => $month->copy()->startOfMonth()->toDateString(),
                                    'date_until' => $month->copy()->endOfMonth()->toDateString(),
                                ],
                            ],
                        ]);
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Category $record): bool => $record->isCustom()),
            ]);
    }
}
