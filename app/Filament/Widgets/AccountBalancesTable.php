<?php

namespace App\Filament\Widgets;

use App\Models\Account;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class AccountBalancesTable extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Saldo por Conta';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Account::query()
                    ->where('user_id', auth()->id())
                    ->where('is_active', true)
            )
            ->defaultSort('balance', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('institution')
                    ->label('Instituição')
                    ->badge()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Conta')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Account::typeLabels()[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('BRL', locale: 'pt_BR')
                    ->weight('bold')
                    ->color(fn (?string $state): string => (float) $state >= 0 ? 'success' : 'danger')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Saldo Total')
                            ->money('BRL', locale: 'pt_BR')
                    ),
            ]);
    }
}
