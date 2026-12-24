<?php

namespace App\Filament\Resources\CategoryBudgets\Widgets\Concerns;

trait ResolvesBudgetTableFilters
{
    protected function resolveBillScope(): string
    {
        $value = $this->tableFilters['bill_scope']['value'] ?? 'open';

        return filled($value) ? (string) $value : 'open';
    }

    protected function resolveCreditCardId(): ?int
    {
        $value = $this->tableFilters['credit_card_id']['value'] ?? null;

        return filled($value) ? (int) $value : null;
    }
}
