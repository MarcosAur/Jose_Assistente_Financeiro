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
use UnitEnum;

class CategoryBudgetResource extends Resource
{
    protected static ?string $model = CategoryBudget::class;

    protected static ?string $modelLabel = 'Meta de Gasto';

    protected static ?string $pluralModelLabel = 'Metas de Gasto';

    protected static ?string $navigationLabel = 'Metas de Gasto';

    protected static string|UnitEnum|null $navigationGroup = 'Planejamento';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 3;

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
