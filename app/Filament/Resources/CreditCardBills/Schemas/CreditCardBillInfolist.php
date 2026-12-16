<?php

namespace App\Filament\Resources\CreditCardBills\Schemas;

use App\Models\CreditCardBill;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CreditCardBillInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('creditCard.name')
                    ->label('Cartão'),
                TextEntry::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => CreditCardBill::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'closed' => 'success',
                        'future' => 'info',
                        default => 'gray',
                    }),
                TextEntry::make('due_date')
                    ->label('Vencimento')
                    ->date('d/m/Y'),
                TextEntry::make('closing_date')
                    ->label('Fechamento')
                    ->date('d/m/Y')
                    ->placeholder('-'),
                TextEntry::make('total_amount')
                    ->label('Valor Total')
                    ->money('BRL', locale: 'pt_BR'),
                TextEntry::make('minimum_payment_amount')
                    ->label('Pagamento Mínimo')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('-'),
            ]);
    }
}
