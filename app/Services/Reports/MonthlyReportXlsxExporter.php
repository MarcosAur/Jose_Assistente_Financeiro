<?php

namespace App\Services\Reports;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class MonthlyReportXlsxExporter
{
    private const CURRENCY_FORMAT = 'R$ #,##0.00;-R$ #,##0.00;R$ 0.00';

    private const PERCENT_SIGNED_FORMAT = '+0.0%;-0.0%;0.0%';

    private const PERCENT_FORMAT = '0.0%';

    private const INT_FORMAT = '#,##0';

    private const COLOR_TITLE_BG = '1E293B';

    private const COLOR_SUBTITLE_BG = 'F8FAFC';

    private const COLOR_SECTION_BG = '334155';

    private const COLOR_HEADER_BG = 'E2E8F0';

    private const COLOR_TOTAL_BG = 'F1F5F9';

    private const COLOR_TEXT = '0F172A';

    private const COLOR_MUTED = '475569';

    private const COLOR_WHITE = 'FFFFFF';

    private const COLOR_BORDER = 'CBD5E1';

    private const COLOR_GREEN = '15803D';

    private const COLOR_RED = 'B91C1C';

    public function __construct(private MonthlyReportService $reportService)
    {
    }

    public function suggestedFileName(Carbon $month): string
    {
        return 'resumo-financeiro-' . $month->format('Y-m') . '.xlsx';
    }

    public function exportToFile(User $user, Carbon $month, ?string $targetPath = null): string
    {
        $report = $this->reportService->build($user, $month);

        if ($targetPath !== null) {
            $filePath = $targetPath;
            File::ensureDirectoryExists(dirname($filePath));
        } else {
            $dir = storage_path('app/private/reports');
            File::ensureDirectoryExists($dir);
            $filePath = $dir . '/resumo-financeiro-' . $month->format('Y-m') . '-' . Str::uuid() . '.xlsx';
        }

        $writer = new Writer();
        $writer->openToFile($filePath);

        try {
            $this->writeSummarySheet($writer, $report);
            $this->writeCategoriesSheet($writer, $report);
            $this->writeInvestmentsSheet($writer, $report);
            $this->writeCreditCardsSheet($writer, $report);
            $this->writeStatementSheet($writer, $report);
        } finally {
            $writer->close();
        }

        return $filePath;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeSummarySheet(Writer $writer, array $report): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Resumo do Mês');
        $sheet->setColumnWidth(44, 1);
        $sheet->setColumnWidth(20, 2, 3, 4, 5);

        $meta = $report['meta'];
        $cashflow = $report['cashflow'];
        $investments = $report['investments'];
        $creditCards = $report['credit_cards'];
        $categories = $report['categories'];

        $this->addBanner($writer, "Resumo Financeiro — {$meta['month_label']}", "Usuário: {$meta['user_name']} | Gerado em: {$meta['generated_at']} | Comparativo vs {$meta['previous_month_label']}", 5);
        $this->addEmptyRow($writer);

        // Bloco 1: Fluxo Financeiro do Mês
        $this->addSectionRow($writer, '1. Fluxo Financeiro do Mês', 5);
        $this->addHeaderRow($writer, ['Indicador', 'Mês Atual', 'Mês Anterior', 'Diferença (R$)', 'Diferença (%)']);

        $writer->addRow(new Row([
            Cell::fromValue('Entradas', $this->valueStyle(bold: true)),
            Cell::fromValue($cashflow['income'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_GREEN, true)),
            Cell::fromValue($cashflow['previous_income'], $this->valueStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($cashflow['income_diff'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($cashflow['income_diff']))),
            $this->percentCell($cashflow['income_diff_pct'], true, false, false, $this->signedColor($cashflow['income_diff_pct'])),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Saídas', $this->valueStyle(bold: true)),
            Cell::fromValue($cashflow['expense'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_RED, true)),
            Cell::fromValue($cashflow['previous_expense'], $this->valueStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($cashflow['expense_diff'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($cashflow['expense_diff'], true))),
            $this->percentCell($cashflow['expense_diff_pct'], true, false, false, $this->signedColor($cashflow['expense_diff_pct'], true)),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Saldo do Mês (Entradas - Saídas)', $this->totalStyle()),
            Cell::fromValue($cashflow['net_balance'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($cashflow['net_balance']))),
            Cell::fromValue($cashflow['previous_net_balance'], $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($cashflow['net_balance_diff'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($cashflow['net_balance_diff']))),
            $this->percentCell($cashflow['net_balance_diff_pct'], true, true, true, $this->signedColor($cashflow['net_balance_diff_pct'])),
        ]));

        $this->addEmptyRow($writer);

        // Bloco 2: Investimentos
        $this->addSectionRow($writer, '2. Investimentos', 5);
        $this->addHeaderRow($writer, ['Indicador', 'Valor', 'Qtd. / Detalhe', '', '']);

        $writer->addRow(new Row([
            Cell::fromValue('Quanto Consegui Investir (Entradas)', $this->valueStyle(bold: true)),
            Cell::fromValue($investments['inflows'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_GREEN, true)),
            Cell::fromValue($investments['inflows_count'] . ($investments['inflows_count'] === 1 ? ' aporte' : ' aportes'), $this->valueStyle(color: self::COLOR_MUTED)),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Resgates (Saídas)', $this->valueStyle(bold: true)),
            Cell::fromValue($investments['outflows'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_RED, true)),
            Cell::fromValue($investments['outflows_count'] . ($investments['outflows_count'] === 1 ? ' resgate' : ' resgates'), $this->valueStyle(color: self::COLOR_MUTED)),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Saldo de Investimentos no Mês (Entradas - Saídas)', $this->totalStyle()),
            Cell::fromValue($investments['net_balance'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($investments['net_balance']))),
            Cell::fromValue($investments['source'] === 'account' ? 'Base: conta corrente' : 'Base: API investimentos', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Valor Total em Investimentos (Patrimônio Atual)', $this->totalStyle()),
            Cell::fromValue($investments['total_current_value'], $this->totalStyle(self::CURRENCY_FORMAT, self::COLOR_TEXT)),
            Cell::fromValue($investments['active_assets_count'] . ($investments['active_assets_count'] === 1 ? ' ativo' : ' ativos'), $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
        ]));

        $this->addEmptyRow($writer);

        // Bloco 3: Faturas de Cartão de Crédito
        $this->addSectionRow($writer, '3. Faturas de Cartão de Crédito', 5);
        $this->addHeaderRow($writer, ['Cartão', 'Fatura do Mês', 'Mês Anterior', 'Diferença (R$)', 'Diferença (%)']);

        foreach ($creditCards['items'] as $card) {
            $writer->addRow(new Row([
                Cell::fromValue($card['card_name'], $this->valueStyle()),
                Cell::fromValue($card['current_amount'], $this->valueStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue($card['previous_amount'], $this->valueStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue($card['diff'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($card['diff'], true))),
                $this->percentCell($card['diff_pct'], true, false, false, $this->signedColor($card['diff_pct'], true)),
            ]));
        }

        $writer->addRow(new Row([
            Cell::fromValue('Total Consolidado', $this->totalStyle()),
            Cell::fromValue($creditCards['total_current'], $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($creditCards['total_previous'], $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($creditCards['total_diff'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($creditCards['total_diff'], true))),
            $this->percentCell($creditCards['total_diff_pct'], true, true, true, $this->signedColor($creditCards['total_diff_pct'], true)),
        ]));

        $this->addEmptyRow($writer);

        // Bloco 4: Principais Categorias de Gasto (Top 10)
        $this->addSectionRow($writer, '4. Principais Categorias de Gasto (Top 10)', 5);
        $this->addHeaderRow($writer, ['Categoria', 'Qtd. Compras', 'Gasto no Mês', '% do Total', 'Diferença vs Mês Anterior (%)']);

        $topCategories = array_slice($categories['items'], 0, 10);

        if ($topCategories === []) {
            $this->addInfoRow($writer, 'Nenhuma despesa registrada neste mês.', 5);
        } else {
            foreach ($topCategories as $cat) {
                $writer->addRow(new Row([
                    Cell::fromValue($cat['label'], $this->valueStyle()),
                    Cell::fromValue($cat['count'], $this->valueStyle(self::INT_FORMAT, alignment: CellAlignment::CENTER)),
                    Cell::fromValue($cat['total'], $this->valueStyle(self::CURRENCY_FORMAT)),
                    $this->percentCell($cat['share_pct'], false),
                    $this->percentCell($cat['diff_pct'], true, false, false, $this->signedColor($cat['diff_pct'], true)),
                ]));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeCategoriesSheet(Writer $writer, array $report): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Gastos por Categoria');
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(15, 2);
        $sheet->setColumnWidth(18, 3, 5, 6, 8);
        $sheet->setColumnWidth(14, 4, 7);
        $sheet->setColumnWidth(22, 9);

        $meta = $report['meta'];
        $categories = $report['categories'];

        $this->addBanner($writer, "Gastos por Categoria — {$meta['month_label']}", "Detalhamento de despesas agrupadas por categoria vs {$meta['previous_month_label']}", 9);
        $this->addEmptyRow($writer);

        $this->addHeaderRow($writer, [
            'Categoria',
            'Qtd. Compras',
            'Gasto no Mês',
            '% do Total',
            'Mês Anterior',
            'Diferença (R$)',
            'Diferença (%)',
            'Cota Mensal',
            'Status da Cota',
        ]);

        if ($categories['items'] === []) {
            $this->addInfoRow($writer, 'Nenhuma despesa registrada neste mês.', 9);

            return;
        }

        $totalCount = 0;
        $totalPrevious = 0.0;

        foreach ($categories['items'] as $cat) {
            $totalCount += $cat['count'];
            $totalPrevious += $cat['previous_total'];

            $writer->addRow(new Row([
                Cell::fromValue($cat['label'], $this->valueStyle()),
                Cell::fromValue($cat['count'], $this->valueStyle(self::INT_FORMAT, alignment: CellAlignment::CENTER)),
                Cell::fromValue($cat['total'], $this->valueStyle(self::CURRENCY_FORMAT)),
                $this->percentCell($cat['share_pct'], false),
                Cell::fromValue($cat['previous_total'], $this->valueStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue($cat['diff'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($cat['diff'], true))),
                $this->percentCell($cat['diff_pct'], true, false, false, $this->signedColor($cat['diff_pct'], true)),
                $cat['budget_limit'] !== null
                    ? Cell::fromValue($cat['budget_limit'], $this->valueStyle(self::CURRENCY_FORMAT))
                    : Cell::fromValue('-', $this->valueStyle(color: self::COLOR_MUTED, alignment: CellAlignment::CENTER)),
                Cell::fromValue($cat['budget_status'] ?? '-', $this->valueStyle(color: self::COLOR_MUTED, alignment: CellAlignment::CENTER)),
            ]));
        }

        $totalDiff = round($categories['total'] - $totalPrevious, 2);
        $totalDiffPct = $this->reportService->percentageDiff($categories['total'], $totalPrevious);

        $writer->addRow(new Row([
            Cell::fromValue('Total Geral', $this->totalStyle()),
            Cell::fromValue($totalCount, $this->totalStyle(self::INT_FORMAT, alignment: CellAlignment::CENTER)),
            Cell::fromValue($categories['total'], $this->totalStyle(self::CURRENCY_FORMAT)),
            $this->percentCell(1.0, false, true, true),
            Cell::fromValue(round($totalPrevious, 2), $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($totalDiff, $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($totalDiff, true))),
            $this->percentCell($totalDiffPct, true, true, true, $this->signedColor($totalDiffPct, true)),
            Cell::fromValue('-', $this->totalStyle(alignment: CellAlignment::CENTER)),
            Cell::fromValue('-', $this->totalStyle(alignment: CellAlignment::CENTER)),
        ]));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeInvestmentsSheet(Writer $writer, array $report): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Investimentos');
        $sheet->setColumnWidth(36, 1);
        $sheet->setColumnWidth(22, 2, 3);
        $sheet->setColumnWidth(28, 4);
        $sheet->setColumnWidth(18, 5, 6);

        $meta = $report['meta'];
        $investments = $report['investments'];

        $this->addBanner($writer, "Investimentos — {$meta['month_label']}", 'Aportes, resgates, saldo mensal e carteira ativa atual', 6);
        $this->addEmptyRow($writer);

        $this->addSectionRow($writer, 'Indicadores de Investimentos', 6);
        $this->addHeaderRow($writer, ['Indicador', 'Valor', 'Detalhe', '', '', '']);

        $writer->addRow(new Row([
            Cell::fromValue('Entradas / Aportes no Mês', $this->valueStyle(bold: true)),
            Cell::fromValue($investments['inflows'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_GREEN, true)),
            Cell::fromValue($investments['inflows_count'] . ($investments['inflows_count'] === 1 ? ' aporte' : ' aportes'), $this->valueStyle(color: self::COLOR_MUTED)),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Saídas / Resgates no Mês', $this->valueStyle(bold: true)),
            Cell::fromValue($investments['outflows'], $this->valueStyle(self::CURRENCY_FORMAT, self::COLOR_RED, true)),
            Cell::fromValue($investments['outflows_count'] . ($investments['outflows_count'] === 1 ? ' resgate' : ' resgates'), $this->valueStyle(color: self::COLOR_MUTED)),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
            Cell::fromValue('', $this->valueStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Saldo de Investimentos no Mês (Entradas - Saídas)', $this->totalStyle()),
            Cell::fromValue($investments['net_balance'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($investments['net_balance']))),
            Cell::fromValue($investments['source'] === 'account' ? 'Base: conta corrente' : 'Base: API investimentos', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
        ]));

        $writer->addRow(new Row([
            Cell::fromValue('Valor Total Atual em Investimentos', $this->totalStyle()),
            Cell::fromValue($investments['total_current_value'], $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue($investments['active_assets_count'] . ($investments['active_assets_count'] === 1 ? ' ativo' : ' ativos'), $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
        ]));

        $this->addEmptyRow($writer);

        // Tabela 1: Movimentações no Mês
        $this->addSectionRow($writer, 'Movimentações de Investimentos no Mês', 6);
        $this->addHeaderRow($writer, ['Data', 'Movimento', 'Conta', 'Descrição', 'Valor', '']);

        if ($investments['movements'] === []) {
            $this->addInfoRow($writer, 'Nenhuma movimentação de investimento registrada neste mês.', 6);
        } else {
            foreach ($investments['movements'] as $movement) {
                $writer->addRow(new Row([
                    Cell::fromValue($movement['date'], $this->valueStyle()),
                    Cell::fromValue($movement['movement_type'], $this->valueStyle(color: $movement['is_inflow'] ? self::COLOR_GREEN : self::COLOR_RED)),
                    Cell::fromValue($movement['account'], $this->valueStyle()),
                    Cell::fromValue($movement['description'], $this->valueStyle()),
                    Cell::fromValue($movement['amount'], $this->valueStyle(self::CURRENCY_FORMAT, $movement['is_inflow'] ? self::COLOR_GREEN : self::COLOR_RED)),
                    Cell::fromValue('', $this->valueStyle()),
                ]));
            }
        }

        $this->addEmptyRow($writer);

        // Tabela 2: Carteira Atual de Investimentos Ativos
        $this->addSectionRow($writer, 'Carteira Atual de Investimentos Ativos', 6);
        $this->addHeaderRow($writer, ['Ativo', 'Conta', 'Tipo', 'Saldo Atual', 'Valor Aplicado', 'Rendimento']);

        if ($investments['portfolio'] === []) {
            $this->addInfoRow($writer, 'Nenhum investimento ativo cadastrado.', 6);

            return;
        }

        $totalOriginal = 0.0;
        $hasOriginal = false;
        $totalProfit = 0.0;
        $hasProfit = false;

        foreach ($investments['portfolio'] as $asset) {
            if ($asset['amount_original'] !== null) {
                $totalOriginal += $asset['amount_original'];
                $hasOriginal = true;
            }
            if ($asset['amount_profit'] !== null) {
                $totalProfit += $asset['amount_profit'];
                $hasProfit = true;
            }

            $writer->addRow(new Row([
                Cell::fromValue($asset['name'], $this->valueStyle()),
                Cell::fromValue($asset['account'], $this->valueStyle()),
                Cell::fromValue($asset['type_label'], $this->valueStyle()),
                Cell::fromValue($asset['balance'], $this->valueStyle(self::CURRENCY_FORMAT)),
                $asset['amount_original'] !== null
                    ? Cell::fromValue($asset['amount_original'], $this->valueStyle(self::CURRENCY_FORMAT))
                    : Cell::fromValue('-', $this->valueStyle(color: self::COLOR_MUTED, alignment: CellAlignment::CENTER)),
                $asset['amount_profit'] !== null
                    ? Cell::fromValue($asset['amount_profit'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($asset['amount_profit'])))
                    : Cell::fromValue('-', $this->valueStyle(color: self::COLOR_MUTED, alignment: CellAlignment::CENTER)),
            ]));
        }

        $writer->addRow(new Row([
            Cell::fromValue('Total da Carteira', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue($investments['total_current_value'], $this->totalStyle(self::CURRENCY_FORMAT)),
            $hasOriginal
                ? Cell::fromValue(round($totalOriginal, 2), $this->totalStyle(self::CURRENCY_FORMAT))
                : Cell::fromValue('-', $this->totalStyle(alignment: CellAlignment::CENTER)),
            $hasProfit
                ? Cell::fromValue(round($totalProfit, 2), $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($totalProfit)))
                : Cell::fromValue('-', $this->totalStyle(alignment: CellAlignment::CENTER)),
        ]));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeCreditCardsSheet(Writer $writer, array $report): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Faturas do Cartão');
        $sheet->setColumnWidth(26, 1);
        $sheet->setColumnWidth(16, 2, 3, 4);
        $sheet->setColumnWidth(20, 5, 6, 7);
        $sheet->setColumnWidth(16, 8);

        $meta = $report['meta'];
        $creditCards = $report['credit_cards'];

        $this->addBanner($writer, "Faturas do Cartão — {$meta['month_label']}", "Comparativo de faturas com vencimento em {$meta['month_label']} vs {$meta['previous_month_label']}", 8);
        $this->addEmptyRow($writer);

        // Tabela 1: Comparativo de Faturas
        $this->addSectionRow($writer, 'Comparativo de Faturas (Mês Atual vs Mês Anterior)', 8);
        $this->addHeaderRow($writer, [
            'Cartão',
            'Status',
            'Fechamento',
            'Vencimento',
            'Fatura do Mês',
            'Fatura Mês Anterior',
            'Diferença (R$)',
            'Diferença (%)',
        ]);

        if ($creditCards['items'] === []) {
            $this->addInfoRow($writer, 'Nenhuma fatura encontrada para este mês ou mês anterior.', 8);
        } else {
            foreach ($creditCards['items'] as $card) {
                $writer->addRow(new Row([
                    Cell::fromValue($card['card_name'], $this->valueStyle()),
                    Cell::fromValue($card['status'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                    Cell::fromValue($card['closing_date'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                    Cell::fromValue($card['due_date'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                    Cell::fromValue($card['current_amount'], $this->valueStyle(self::CURRENCY_FORMAT)),
                    Cell::fromValue($card['previous_amount'], $this->valueStyle(self::CURRENCY_FORMAT)),
                    Cell::fromValue($card['diff'], $this->valueStyle(self::CURRENCY_FORMAT, $this->signedColor($card['diff'], true))),
                    $this->percentCell($card['diff_pct'], true, false, false, $this->signedColor($card['diff_pct'], true)),
                ]));
            }

            $writer->addRow(new Row([
                Cell::fromValue('Total Consolidado', $this->totalStyle()),
                Cell::fromValue('', $this->totalStyle()),
                Cell::fromValue('', $this->totalStyle()),
                Cell::fromValue('', $this->totalStyle()),
                Cell::fromValue($creditCards['total_current'], $this->totalStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue($creditCards['total_previous'], $this->totalStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue($creditCards['total_diff'], $this->totalStyle(self::CURRENCY_FORMAT, $this->signedColor($creditCards['total_diff'], true))),
                $this->percentCell($creditCards['total_diff_pct'], true, true, true, $this->signedColor($creditCards['total_diff_pct'], true)),
            ]));
        }

        $this->addEmptyRow($writer);

        // Tabela 2: Lançamentos das Faturas do Mês
        $this->addSectionRow($writer, 'Lançamentos das Faturas do Mês', 8);
        $this->addHeaderRow($writer, ['Data', 'Cartão', 'Descrição', 'Categoria', 'Fluxo', 'Valor', '', '']);

        if ($creditCards['bill_transactions'] === []) {
            $this->addInfoRow($writer, 'Nenhum lançamento vinculado às faturas deste mês.', 8);

            return;
        }

        foreach ($creditCards['bill_transactions'] as $tx) {
            $writer->addRow(new Row([
                Cell::fromValue($tx['date'], $this->valueStyle()),
                Cell::fromValue($tx['card_name'], $this->valueStyle()),
                Cell::fromValue($tx['description'], $this->valueStyle()),
                Cell::fromValue($tx['category'], $this->valueStyle()),
                Cell::fromValue($tx['direction_label'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                Cell::fromValue($tx['amount'], $this->valueStyle(self::CURRENCY_FORMAT)),
                Cell::fromValue('', $this->valueStyle()),
                Cell::fromValue('', $this->valueStyle()),
            ]));
        }

        $writer->addRow(new Row([
            Cell::fromValue('Total de Lançamentos', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue($creditCards['bill_transactions_total'], $this->totalStyle(self::CURRENCY_FORMAT)),
            Cell::fromValue('', $this->totalStyle()),
            Cell::fromValue('', $this->totalStyle()),
        ]));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeStatementSheet(Writer $writer, array $report): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Extrato do Mês');
        $sheet->setColumnWidth(18, 1);
        $sheet->setColumnWidth(14, 2, 7);
        $sheet->setColumnWidth(24, 3, 6);
        $sheet->setColumnWidth(20, 4);
        $sheet->setColumnWidth(40, 5);
        $sheet->setColumnWidth(28, 8);
        $sheet->setColumnWidth(18, 9);

        $meta = $report['meta'];
        $statement = $report['statement'];

        $this->addBanner($writer, "Extrato do Mês — {$meta['month_label']}", 'Todas as transações consideradas e ignoradas no período', 9);
        $this->addEmptyRow($writer);

        $this->addHeaderRow($writer, [
            'Data',
            'Tipo',
            'Origem',
            'Conta',
            'Descrição',
            'Categoria',
            'Fluxo',
            'Classificação',
            'Valor',
        ]);

        if ($statement === []) {
            $this->addInfoRow($writer, 'Nenhuma transação encontrada neste mês.', 9);

            return;
        }

        foreach ($statement as $row) {
            $amountColor = match ($row['classification']) {
                'income', 'investment_in', 'investment_api_in' => self::COLOR_GREEN,
                'expense', 'investment_out', 'investment_api_out' => self::COLOR_RED,
                default => self::COLOR_MUTED,
            };

            $writer->addRow(new Row([
                Cell::fromValue($row['date'], $this->valueStyle()),
                Cell::fromValue($row['type_label'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                Cell::fromValue($row['origin'], $this->valueStyle()),
                Cell::fromValue($row['account'], $this->valueStyle()),
                Cell::fromValue($row['description'], $this->valueStyle()),
                Cell::fromValue($row['category'], $this->valueStyle()),
                Cell::fromValue($row['direction_label'], $this->valueStyle(alignment: CellAlignment::CENTER)),
                Cell::fromValue($row['classification_label'], $this->valueStyle(color: self::COLOR_MUTED)),
                Cell::fromValue($row['amount'], $this->valueStyle(self::CURRENCY_FORMAT, $amountColor)),
            ]));
        }
    }

    private function addBanner(Writer $writer, string $title, string $subtitle, int $colCount): void
    {
        $titleCells = [Cell::fromValue($title, $this->titleStyle())];
        $subtitleCells = [Cell::fromValue($subtitle, $this->subtitleStyle())];

        for ($i = 1; $i < $colCount; $i++) {
            $titleCells[] = Cell::fromValue('', $this->titleStyle());
            $subtitleCells[] = Cell::fromValue('', $this->subtitleStyle());
        }

        $writer->addRow(new Row($titleCells));
        $writer->addRow(new Row($subtitleCells));
    }

    private function addSectionRow(Writer $writer, string $title, int $colCount): void
    {
        $cells = [Cell::fromValue($title, $this->sectionStyle())];

        for ($i = 1; $i < $colCount; $i++) {
            $cells[] = Cell::fromValue('', $this->sectionStyle());
        }

        $writer->addRow(new Row($cells));
    }

    /**
     * @param  array<int, string>  $headers
     */
    private function addHeaderRow(Writer $writer, array $headers): void
    {
        $cells = array_map(
            fn (string $header): Cell => Cell::fromValue($header, $this->headerStyle()),
            $headers
        );

        $writer->addRow(new Row($cells));
    }

    private function addInfoRow(Writer $writer, string $message, int $colCount): void
    {
        $cells = [Cell::fromValue($message, $this->valueStyle(color: self::COLOR_MUTED))];

        for ($i = 1; $i < $colCount; $i++) {
            $cells[] = Cell::fromValue('', $this->valueStyle());
        }

        $writer->addRow(new Row($cells));
    }

    private function addEmptyRow(Writer $writer): void
    {
        $writer->addRow(new Row([Cell::fromValue('')]));
    }

    private function percentCell(
        ?float $value,
        bool $signed = true,
        bool $bold = false,
        bool $isTotal = false,
        ?string $color = null
    ): Cell {
        if ($value === null) {
            $style = $isTotal
                ? $this->totalStyle(color: self::COLOR_MUTED, alignment: CellAlignment::CENTER)
                : $this->valueStyle(color: self::COLOR_MUTED, bold: $bold, alignment: CellAlignment::CENTER);

            return Cell::fromValue('N/A', $style);
        }

        $format = $signed ? self::PERCENT_SIGNED_FORMAT : self::PERCENT_FORMAT;
        $style = $isTotal
            ? $this->totalStyle($format, $color, CellAlignment::RIGHT)
            : $this->valueStyle($format, $color, $bold, CellAlignment::RIGHT);

        return Cell::fromValue($value, $style);
    }

    private function signedColor(?float $value, bool $invert = false): ?string
    {
        if ($value === null || $value == 0.0) {
            return self::COLOR_MUTED;
        }

        $isGood = $invert ? $value < 0 : $value > 0;

        return $isGood ? self::COLOR_GREEN : self::COLOR_RED;
    }

    private function titleStyle(): Style
    {
        return (new Style())
            ->setFontBold()
            ->setFontSize(13)
            ->setFontColor(self::COLOR_WHITE)
            ->setBackgroundColor(self::COLOR_TITLE_BG);
    }

    private function subtitleStyle(): Style
    {
        return (new Style())
            ->setFontSize(10)
            ->setFontColor(self::COLOR_MUTED)
            ->setBackgroundColor(self::COLOR_SUBTITLE_BG)
            ->setBorder(new Border(
                new BorderPart(Border::BOTTOM, self::COLOR_BORDER, Border::WIDTH_THIN, Border::STYLE_SOLID)
            ));
    }

    private function sectionStyle(): Style
    {
        return (new Style())
            ->setFontBold()
            ->setFontSize(11)
            ->setFontColor(self::COLOR_WHITE)
            ->setBackgroundColor(self::COLOR_SECTION_BG);
    }

    private function headerStyle(): Style
    {
        return (new Style())
            ->setFontBold()
            ->setFontSize(10)
            ->setFontColor(self::COLOR_TEXT)
            ->setBackgroundColor(self::COLOR_HEADER_BG)
            ->setBorder(new Border(
                new BorderPart(Border::BOTTOM, self::COLOR_BORDER, Border::WIDTH_THIN, Border::STYLE_SOLID)
            ));
    }

    private function totalStyle(
        ?string $format = null,
        ?string $color = null,
        ?string $alignment = null
    ): Style {
        $style = (new Style())
            ->setFontBold()
            ->setFontSize(10)
            ->setFontColor($color ?? self::COLOR_TEXT)
            ->setBackgroundColor(self::COLOR_TOTAL_BG)
            ->setBorder(new Border(
                new BorderPart(Border::TOP, self::COLOR_BORDER, Border::WIDTH_THIN, Border::STYLE_SOLID),
                new BorderPart(Border::BOTTOM, self::COLOR_BORDER, Border::WIDTH_THIN, Border::STYLE_SOLID)
            ));

        if ($format !== null) {
            $style->setFormat($format);
        }

        if ($alignment !== null) {
            $style->setCellAlignment($alignment);
        }

        return $style;
    }

    private function valueStyle(
        ?string $format = null,
        ?string $color = null,
        bool $bold = false,
        ?string $alignment = null
    ): Style {
        $style = (new Style())
            ->setFontSize(10)
            ->setFontColor($color ?? self::COLOR_TEXT);

        if ($bold) {
            $style->setFontBold();
        }

        if ($format !== null) {
            $style->setFormat($format);
        }

        if ($alignment !== null) {
            $style->setCellAlignment($alignment);
        }

        return $style;
    }
}
