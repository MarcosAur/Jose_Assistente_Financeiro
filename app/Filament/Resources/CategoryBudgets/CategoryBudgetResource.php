<?php

namespace App\Filament\Resources\CategoryBudgets;

use App\Filament\Resources\CategoryBudgets\Pages\CreateCategoryBudget;
use App\Filament\Resources\CategoryBudgets\Pages\EditCategoryBudget;
use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\Schemas\CategoryBudgetForm;
use App\Filament\Resources\CategoryBudgets\Tables\CategoryBudgetsTable;
use App\Models\CategoryBudget;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoryBudgetResource extends Resource
{
    protected static ?string $model = CategoryBudget::class;

    protected static ?string $modelLabel = 'Cota por Categoria';

    protected static ?string $pluralModelLabel = 'Cotas por Categoria';

    protected static ?string $navigationLabel = 'Cotas por Categoria';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return CategoryBudgetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CategoryBudgetsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategoryBudgets::route('/'),
            'create' => CreateCategoryBudget::route('/create'),
            'edit' => EditCategoryBudget::route('/{record}/edit'),
        ];
    }
}
