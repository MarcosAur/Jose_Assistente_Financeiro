<?php

namespace App\Filament\Resources\RecurringItems;

use App\Filament\Resources\RecurringItems\Pages\CreateRecurringItem;
use App\Filament\Resources\RecurringItems\Pages\EditRecurringItem;
use App\Filament\Resources\RecurringItems\Pages\ListRecurringItems;
use App\Filament\Resources\RecurringItems\Schemas\RecurringItemForm;
use App\Filament\Resources\RecurringItems\Tables\RecurringItemsTable;
use App\Models\RecurringItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class RecurringItemResource extends Resource
{
    protected static ?string $model = RecurringItem::class;

    protected static ?string $modelLabel = 'Item Fixo';

    protected static ?string $pluralModelLabel = 'Itens Fixos';

    protected static ?string $navigationLabel = 'Itens Fixos';

    protected static string|UnitEnum|null $navigationGroup = 'Planejamento';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return RecurringItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RecurringItemsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecurringItems::route('/'),
            'create' => CreateRecurringItem::route('/create'),
            'edit' => EditRecurringItem::route('/{record}/edit'),
        ];
    }
}
