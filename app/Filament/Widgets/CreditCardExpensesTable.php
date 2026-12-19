<?php

namespace App\Filament\Widgets;

use App\Models\CreditCard;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class CreditCardExpensesTable extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Despesas por Cartão';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CreditCard::query()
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
                    ->label('Cartão')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('closing_day')
                    ->label('Fechamento')
                    ->formatStateUsing(fn (?int $state): string => $state ? "Dia {$state}" : '—')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('open_bill')
                    ->label('Fatura Atual (Calc.)')
                    ->state(fn (CreditCard $record): float => $record->calculatedOpenBillAmount())
                    ->money('BRL', locale: 'pt_BR'),
                TextColumn::make('after_closing')
                    ->label('Após Próximo Fechamento')
                    ->state(fn (CreditCard $record): float => $record->futureAfterNextClosingTotal())
                    ->money('BRL', locale: 'pt_BR')
                    ->color(fn (float $state): string => $state > 0 ? 'warning' : 'success'),
                TextColumn::make('balance')
                    ->label('Dívida Total')
                    ->money('BRL', locale: 'pt_BR')
                    ->weight('bold')
                    ->color(fn (?string $state): string => (float) $state > 0 ? 'danger' : 'success')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total nos Cartões')
                            ->money('BRL', locale: 'pt_BR')
                    ),
            ]);
    }
}
