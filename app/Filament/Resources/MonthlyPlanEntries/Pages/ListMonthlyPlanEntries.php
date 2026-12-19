<?php

namespace App\Filament\Resources\MonthlyPlanEntries\Pages;

use App\Actions\GenerateMonthlyPlan;
use App\Filament\Resources\MonthlyPlanEntries\MonthlyPlanEntryResource;
use App\Filament\Resources\MonthlyPlanEntries\Widgets\MonthlyPlanStatsWidget;
use App\Models\MonthlyPlanEntry;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ListMonthlyPlanEntries extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = MonthlyPlanEntryResource::class;

    #[Url(as: 'mes')]
    public ?string $selectedMonth = null;

    public function getSelectedMonth(): string
    {
        return $this->selectedMonth ?: now()->addMonthNoOverflow()->format('Y-m');
    }

    public function setSelectedMonth(string $month): void
    {
        $this->selectedMonth = $month;
        $this->resetPage();
    }

    protected function getTableQuery(): ?Builder
    {
        return parent::getTableQuery()
            ?->where('reference_month', $this->getSelectedMonth());
    }

    protected function getHeaderWidgets(): array
    {
        return [
            MonthlyPlanStatsWidget::class,
        ];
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
                ->label(fn (): string => MonthlyPlanEntry::monthLabel($this->getSelectedMonth()))
                ->icon(Heroicon::OutlinedCalendar)
                ->color('gray')
                ->form([
                    Select::make('reference_month')
                        ->label('Ir para o mês')
                        ->options(fn (): array => MonthlyPlanEntry::availableMonthsForUser(auth()->id()))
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
            Action::make('generateMonth')
                ->label('Gerar / Planejar Mês')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('primary')
                ->form([
                    Select::make('reference_month')
                        ->label('Mês de Referência')
                        ->options(fn (): array => MonthlyPlanEntry::editableMonths())
                        ->default(function (): string {
                            $selected = $this->getSelectedMonth();

                            return MonthlyPlanEntry::isMonthEditable($selected)
                                ? $selected
                                : now()->addMonthNoOverflow()->format('Y-m');
                        })
                        ->required(),
                    Radio::make('source')
                        ->label('Base de valores')
                        ->options([
                            'previous_month' => 'Copiar valores do mês anterior',
                            'default' => 'Usar valores padrão dos itens fixos',
                        ])
                        ->default('previous_month')
                        ->required(),
                ])
                ->action(function (array $data, GenerateMonthlyPlan $generator): void {
                    $created = $generator->generate(
                        auth()->user(),
                        $data['reference_month'],
                        $data['source']
                    );

                    $this->setSelectedMonth($data['reference_month']);

                    $monthLabel = MonthlyPlanEntry::monthLabel($data['reference_month']);

                    Notification::make()
                        ->title("Planejamento de {$monthLabel} atualizado")
                        ->body("{$created} " . ($created === 1 ? 'lançamento adicionado.' : 'lançamentos adicionados.'))
                        ->success()
                        ->send();
                }),
            CreateAction::make()
                ->label('Novo Lançamento'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tudo'),
            'expense' => Tab::make('Saídas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', MonthlyPlanEntry::TYPE_EXPENSE)),
            'income' => Tab::make('Entradas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', MonthlyPlanEntry::TYPE_INCOME)),
        ];
    }

    private function adjacentMonth(int $direction): ?string
    {
        $months = array_keys(MonthlyPlanEntry::availableMonthsForUser(auth()->id()));
        sort($months);

        $index = array_search($this->getSelectedMonth(), $months, true);

        if ($index === false) {
            return null;
        }

        return $months[$index + $direction] ?? null;
    }
}
