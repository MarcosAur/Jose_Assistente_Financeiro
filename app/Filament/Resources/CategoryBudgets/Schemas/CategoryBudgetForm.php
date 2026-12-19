<?php

namespace App\Filament\Resources\CategoryBudgets\Schemas;

use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\Transaction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CategoryBudgetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category')
                    ->label('Categoria')
                    ->searchable()
                    ->required()
                    ->options(function (?CategoryBudget $record): array {
                        $existingCategories = CategoryBudget::query()
                            ->where('user_id', auth()->id())
                            ->when($record !== null, fn ($q) => $q->where('id', '!=', $record->id))
                            ->pluck('category')
                            ->all();

                        $options = [];

                        foreach (Category::query()->orderBy('title')->get(['slug', 'pluggy_name', 'title']) as $cat) {
                            $key = $cat->effectiveMerchantCategory();

                            if ($key === 'Credit card payment' || $cat->slug === 'credit-card-payment') {
                                continue;
                            }

                            if (in_array($key, $existingCategories, true)) {
                                continue;
                            }

                            $options[$key] = $cat->title;
                        }

                        $transactionCategories = Transaction::query()
                            ->where('user_id', auth()->id())
                            ->whereNotNull('merchant_category')
                            ->where('merchant_category', '!=', 'Credit card payment')
                            ->when($existingCategories !== [], fn ($q) => $q->whereNotIn('merchant_category', $existingCategories))
                            ->distinct()
                            ->pluck('merchant_category');

                        foreach ($transactionCategories as $catName) {
                            if (! array_key_exists($catName, $options)) {
                                $options[$catName] = Category::translate($catName);
                            }
                        }

                        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

                        return $options;
                    })
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn ($rule) => $rule->where('user_id', auth()->id())
                    )
                    ->validationMessages([
                        'unique' => 'Já existe uma cota cadastrada para esta categoria.',
                    ]),
                TextInput::make('monthly_limit')
                    ->label('Cota mensal')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0.01)
                    ->required(),
                TextInput::make('alert_threshold')
                    ->label('Alerta de proximidade')
                    ->numeric()
                    ->suffix('%')
                    ->default(80)
                    ->minValue(1)
                    ->maxValue(100)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Ativa')
                    ->default(true),
            ]);
    }
}
