<?php

namespace App\Filament\Resources\AiAnalyses;

use App\Filament\Resources\AiAnalyses\Pages\CreateAiAnalysis;
use App\Filament\Resources\AiAnalyses\Pages\ListAiAnalyses;
use App\Filament\Resources\AiAnalyses\Pages\ViewAiAnalysis;
use App\Filament\Resources\AiAnalyses\Schemas\AiAnalysisForm;
use App\Filament\Resources\AiAnalyses\Schemas\AiAnalysisInfolist;
use App\Filament\Resources\AiAnalyses\Tables\AiAnalysesTable;
use App\Models\AiAnalysis;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AiAnalysisResource extends Resource
{
    protected static ?string $model = AiAnalysis::class;

    protected static ?string $modelLabel = 'Análise Financeira';

    protected static ?string $pluralModelLabel = 'Análises Financeiras';

    protected static ?string $navigationLabel = 'Análises Financeiras';

    protected static string|UnitEnum|null $navigationGroup = 'Consultor IA';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return AiAnalysisForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AiAnalysisInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiAnalysesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiAnalyses::route('/'),
            'create' => CreateAiAnalysis::route('/create'),
            'view' => ViewAiAnalysis::route('/{record}'),
        ];
    }
}
