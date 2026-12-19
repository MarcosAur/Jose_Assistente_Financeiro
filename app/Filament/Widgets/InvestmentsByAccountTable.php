<?php

namespace App\Filament\Widgets;

use App\Models\Account;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InvestmentsByAccountTable extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Investimentos por Conta';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Account::query()
                    ->where('user_id', auth()->id())
                    ->whereHas('investments', fn (Builder $query): Builder => $query->where('status', 'ACTIVE'))
                    ->withCount([
                        'investments as active_investments_count' => fn (Builder $query): Builder => $query->where('status', 'ACTIVE'),
                    ])
                    ->withSum([
                        'investments as active_investments_original' => fn (Builder $query): Builder => $query->where('status', 'ACTIVE'),
                    ], 'amount_original')
                    ->withSum([
                        'investments as active_investments_profit' => fn (Builder $query): Builder => $query->where('status', 'ACTIVE'),
                    ], 'amount_profit')
                    ->withSum([
                        'investments as active_investments_balance' => fn (Builder $query): Builder => $query->where('status', 'ACTIVE'),
                    ], 'balance')
            )
            ->defaultSort('active_investments_balance', 'desc')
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
                TextColumn::make('active_investments_count')
                    ->label('Ativos')
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total')
                    ),
                TextColumn::make('active_investments_original')
                    ->label('Valor Aplicado')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('—')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total Aplicado')
                            ->money('BRL', locale: 'pt_BR')
                    ),
                TextColumn::make('active_investments_profit')
                    ->label('Rendimento')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('—')
                    ->color(fn (?string $state): string => (float) $state >= 0 ? 'success' : 'danger')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total Rendimento')
                            ->money('BRL', locale: 'pt_BR')
                    ),
                TextColumn::make('active_investments_balance')
                    ->label('Saldo Investido')
                    ->money('BRL', locale: 'pt_BR')
                    ->weight('bold')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total Investido')
                            ->money('BRL', locale: 'pt_BR')
                    ),
            ]);
    }
}
