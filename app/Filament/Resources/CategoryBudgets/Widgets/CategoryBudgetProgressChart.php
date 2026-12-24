<?php

namespace App\Filament\Resources\CategoryBudgets\Widgets;

use App\Filament\Resources\CategoryBudgets\Pages\ListCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\Widgets\Concerns\ResolvesBudgetTableFilters;
use App\Models\CategoryBudget;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageTable;

class CategoryBudgetProgressChart extends ChartWidget
{
    use InteractsWithPageTable;
    use ResolvesBudgetTableFilters;

    protected ?string $heading = 'Gasto no Cartão vs Ainda Disponível por Categoria';

    protected int|string|array $columnSpan = [
        'md' => 2,
    ];

    protected function getTablePage(): string
    {
        return ListCategoryBudgets::class;
    }

    protected function getData(): array
    {
        return CategoryBudget::buildBarChartData(
            (int) auth()->id(),
            $this->resolveBillScope(),
            $this->resolveCreditCardId()
        );
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
