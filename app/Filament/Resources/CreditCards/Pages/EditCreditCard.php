<?php

namespace App\Filament\Resources\CreditCards\Pages;

use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\CreditCards\CreditCardResource;
use Filament\Resources\Pages\EditRecord;

class EditCreditCard extends EditRecord
{
    protected static string $resource = CreditCardResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function afterSave(): void
    {
        app(SyncPluggyTransactions::class)->recalculateBillAssociations($this->record);
    }
}
