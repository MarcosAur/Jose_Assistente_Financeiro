<?php

namespace App\Filament\Resources\SavingsBoxes;

use App\Filament\Resources\SavingsBoxes\Pages\CreateSavingsBox;
use App\Filament\Resources\SavingsBoxes\Pages\EditSavingsBox;
use App\Filament\Resources\SavingsBoxes\Pages\ListSavingsBoxes;
use App\Filament\Resources\SavingsBoxes\RelationManagers\MovementsRelationManager;
use App\Filament\Resources\SavingsBoxes\Schemas\SavingsBoxForm;
use App\Filament\Resources\SavingsBoxes\Tables\SavingsBoxesTable;
use App\Models\SavingsBox;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SavingsBoxResource extends Resource
{
    protected static ?string $model = SavingsBox::class;

    protected static ?string $modelLabel = 'Caixa';

    protected static ?string $pluralModelLabel = 'Caixas';

    protected static ?string $navigationLabel = 'Caixas';

    protected static string|UnitEnum|null $navigationGroup = 'Planejamento';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return SavingsBoxForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SavingsBoxesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            MovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSavingsBoxes::route('/'),
            'create' => CreateSavingsBox::route('/create'),
            'edit' => EditSavingsBox::route('/{record}/edit'),
        ];
    }
}
