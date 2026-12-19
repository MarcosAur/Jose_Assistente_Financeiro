<?php

namespace App\Filament\Resources\MonthlyPlanEntries;

use App\Filament\Resources\MonthlyPlanEntries\Pages\CreateMonthlyPlanEntry;
use App\Filament\Resources\MonthlyPlanEntries\Pages\EditMonthlyPlanEntry;
use App\Filament\Resources\MonthlyPlanEntries\Pages\ListMonthlyPlanEntries;
use App\Filament\Resources\MonthlyPlanEntries\Schemas\MonthlyPlanEntryForm;
use App\Filament\Resources\MonthlyPlanEntries\Tables\MonthlyPlanEntriesTable;
use App\Models\MonthlyPlanEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class MonthlyPlanEntryResource extends Resource
{
    protected static ?string $model = MonthlyPlanEntry::class;

    protected static ?string $modelLabel = 'Lançamento Mensal';

    protected static ?string $pluralModelLabel = 'Planejamento Mensal';

    protected static ?string $navigationLabel = 'Planejamento Mensal';

    protected static string|UnitEnum|null $navigationGroup = 'Planejamento';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof MonthlyPlanEntry && $record->isEditable();
    }

    public static function form(Schema $schema): Schema
    {
        return MonthlyPlanEntryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MonthlyPlanEntriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMonthlyPlanEntries::route('/'),
            'create' => CreateMonthlyPlanEntry::route('/create'),
            'edit' => EditMonthlyPlanEntry::route('/{record}/edit'),
        ];
    }
}
