<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AccountBalancesOverview;
use App\Filament\Widgets\AccountBalancesTable;
use App\Filament\Widgets\CreditCardBillsChart;
use App\Filament\Widgets\CreditCardExpensesTable;
use App\Filament\Widgets\InvestmentsByAccountTable;
use App\Filament\Widgets\MonthlySpendingByTypeChart;
use App\Services\Reports\MonthlyReportService;
use App\Services\Reports\MonthlyReportXlsxExporter;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Dashboards';

    protected static ?string $title = 'Dashboards';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportMonthlyReport')
                ->label('Exportar Relatório (XLSX)')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('primary')
                ->form([
                    Select::make('reference_month')
                        ->label('Mês de Referência')
                        ->options(fn (): array => app(MonthlyReportService::class)->availableMonthsForUser(auth()->user()))
                        ->default(fn (): string => now()->format('Y-m'))
                        ->required(),
                ])
                ->action(function (array $data, MonthlyReportXlsxExporter $exporter): BinaryFileResponse {
                    $month = Carbon::createFromFormat('Y-m', $data['reference_month'])->startOfMonth();
                    $path = $exporter->exportToFile(auth()->user(), $month);

                    return response()
                        ->download($path, $exporter->suggestedFileName($month), [
                            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->deleteFileAfterSend(true);
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)
                    ->schema($this->getWidgetsSchemaComponents([
                        AccountBalancesOverview::class,
                    ])),
                Section::make('Contas')
                    ->description('Saldo ativo agrupado por conta')
                    ->icon(Heroicon::OutlinedBuildingLibrary)
                    ->collapsible()
                    ->collapsed()
                    ->schema($this->getWidgetsSchemaComponents([
                        AccountBalancesTable::class,
                    ])),
                Section::make('Cartões de Crédito')
                    ->description('Despesas e faturas agrupadas por cartão')
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->collapsible()
                    ->collapsed()
                    ->schema($this->getWidgetsSchemaComponents([
                        CreditCardExpensesTable::class,
                    ])),
                Section::make('Investimentos')
                    ->description('Resumo dos investimentos ativos agrupados por conta')
                    ->icon(Heroicon::OutlinedArrowTrendingUp)
                    ->collapsible()
                    ->collapsed()
                    ->schema($this->getWidgetsSchemaComponents([
                        InvestmentsByAccountTable::class,
                    ])),
                Grid::make(2)
                    ->schema($this->getWidgetsSchemaComponents([
                        CreditCardBillsChart::class,
                        MonthlySpendingByTypeChart::class,
                    ])),
            ]);
    }
}
