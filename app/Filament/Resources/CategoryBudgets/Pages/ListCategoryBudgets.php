<?php

namespace App\Filament\Resources\CategoryBudgets\Pages;

use App\Actions\CheckCategoryBudgetAlerts;
use App\Actions\ImportOpenBillCategoryBudgets;
use App\Filament\Resources\CategoryBudgets\CategoryBudgetResource;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetOverviewChart;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetProgressChart;
use App\Filament\Resources\CategoryBudgets\Widgets\CategoryBudgetStatsWidget;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCategoryBudgets extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = CategoryBudgetResource::class;

    public function mount(): void
    {
        parent::mount();

        if (auth()->check()) {
            app(CheckCategoryBudgetAlerts::class)->sendNotifications(auth()->user());
        }
    }

    public function getBillScope(): string
    {
        $value = $this->getTableFilterState('bill_scope')['value'] ?? 'open';

        return filled($value) ? (string) $value : 'open';
    }

    public function getCreditCardId(): ?int
    {
        $value = $this->getTableFilterState('credit_card_id')['value'] ?? null;

        return filled($value) ? (int) $value : null;
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return [
            'md' => 3,
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CategoryBudgetStatsWidget::class,
            CategoryBudgetProgressChart::class,
            CategoryBudgetOverviewChart::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importOpenBillCategories')
                ->label('Importar da Fatura Aberta')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (ImportOpenBillCategoryBudgets $importer): void {
                    $created = $importer->import(auth()->user());

                    Notification::make()
                        ->title($created > 0 ? 'Categorias importadas' : 'Nenhuma nova categoria para importar')
                        ->body($created > 0
                            ? "{$created} ".($created === 1 ? 'meta zerada criada a partir da fatura aberta.' : 'metas zeradas criadas a partir da fatura aberta.')
                            : 'Todas as categorias da fatura aberta já possuem meta cadastrada.')
                        ->status($created > 0 ? 'success' : 'info')
                        ->send();
                }),
            CreateAction::make()
                ->label('Nova Meta'),
        ];
    }
}
