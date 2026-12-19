<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

class ListCategories extends ListRecords
{
    protected static string $resource = CategoryResource::class;

    #[Url(as: 'mes')]
    public ?string $selectedMonth = null;

    /**
     * @var array<string, array{total: float, count: int}>|null
     */
    private ?array $monthlySpending = null;

    public function getSelectedMonth(): string
    {
        return $this->selectedMonth ?: now()->format('Y-m');
    }

    public function getSelectedMonthCarbon(): Carbon
    {
        return Carbon::createFromFormat('Y-m', $this->getSelectedMonth())->startOfMonth();
    }

    public function setSelectedMonth(string $month): void
    {
        $this->selectedMonth = $month;
        $this->monthlySpending = null;
        $this->resetPage();
    }

    /**
     * @return array<string, array{total: float, count: int}>
     */
    public function getMonthlySpending(): array
    {
        if ($this->monthlySpending === null) {
            $this->monthlySpending = Category::monthlySpendingSummary(
                (int) auth()->id(),
                $this->getSelectedMonthCarbon()
            );
        }

        return $this->monthlySpending;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previousMonth')
                ->label('Mês Anterior')
                ->icon(Heroicon::OutlinedChevronLeft)
                ->color('gray')
                ->disabled(fn (): bool => $this->adjacentMonth(-1) === null)
                ->action(function (): void {
                    $target = $this->adjacentMonth(-1);

                    if ($target !== null) {
                        $this->setSelectedMonth($target);
                    }
                }),
            Action::make('selectMonth')
                ->label(fn (): string => Category::recentMonthsOptions(12)[$this->getSelectedMonth()] ?? $this->getSelectedMonthCarbon()->format('m/Y'))
                ->icon(Heroicon::OutlinedCalendar)
                ->color('gray')
                ->form([
                    Select::make('reference_month')
                        ->label('Ir para o mês')
                        ->options(fn (): array => Category::recentMonthsOptions(12))
                        ->default(fn (): string => $this->getSelectedMonth())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->setSelectedMonth($data['reference_month']);
                }),
            Action::make('nextMonth')
                ->label('Próximo Mês')
                ->icon(Heroicon::OutlinedChevronRight)
                ->iconPosition('after')
                ->color('gray')
                ->disabled(fn (): bool => $this->adjacentMonth(1) === null)
                ->action(function (): void {
                    $target = $this->adjacentMonth(1);

                    if ($target !== null) {
                        $this->setSelectedMonth($target);
                    }
                }),
            CreateAction::make()
                ->label('Nova Categoria'),
        ];
    }

    private function adjacentMonth(int $direction): ?string
    {
        $months = array_keys(Category::recentMonthsOptions(12));
        sort($months);

        $index = array_search($this->getSelectedMonth(), $months, true);

        if ($index === false) {
            return null;
        }

        return $months[$index + $direction] ?? null;
    }
}
