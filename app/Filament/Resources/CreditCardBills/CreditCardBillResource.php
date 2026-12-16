<?php

namespace App\Filament\Resources\CreditCardBills;

use App\Filament\Resources\CreditCardBills\Pages\ListCreditCardBills;
use App\Filament\Resources\CreditCardBills\Pages\ViewCreditCardBill;
use App\Filament\Resources\CreditCardBills\RelationManagers\TransactionsRelationManager;
use App\Filament\Resources\CreditCardBills\Schemas\CreditCardBillInfolist;
use App\Filament\Resources\CreditCardBills\Tables\CreditCardBillsTable;
use App\Models\CreditCardBill;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CreditCardBillResource extends Resource
{
    protected static ?string $model = CreditCardBill::class;

    protected static ?string $modelLabel = 'Fatura';

    protected static ?string $pluralModelLabel = 'Faturas';

    protected static ?string $navigationLabel = 'Faturas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('user_id', auth()->id())
            ->with('creditCard')
            ->withCount('transactions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return CreditCardBillInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CreditCardBillsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditCardBills::route('/'),
            'view' => ViewCreditCardBill::route('/{record}'),
        ];
    }
}
