<?php

namespace App\Filament\Resources\RecurringItems\Pages;

use App\Filament\Resources\RecurringItems\RecurringItemResource;
use App\Models\RecurringItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListRecurringItems extends ListRecords
{
    protected static string $resource = RecurringItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos'),
            'expense' => Tab::make('Despesas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', RecurringItem::TYPE_EXPENSE)),
            'income' => Tab::make('Receitas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', RecurringItem::TYPE_INCOME)),
        ];
    }
}
