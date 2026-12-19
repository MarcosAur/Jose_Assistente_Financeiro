<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\CreditCard;
use App\Models\CreditCardBill;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Reports\MonthlyReportService;
use App\Services\Reports\MonthlyReportXlsxExporter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class MonthlyReportXlsxTest extends TestCase
{
    use RefreshDatabase;

    public function test_builds_accurate_monthly_report_with_categories_investments_and_card_bill_diffs(): void
    {
        $month = now()->startOfMonth();
        $prevMonth = $month->copy()->subMonthNoOverflow();

        $user = User::factory()->create(['name' => 'Marcos']);
        $otherUser = User::factory()->create(['name' => 'Outro']);

        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Nubank',
            'balance' => 3000,
        ]);

        $cardA = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Platinum',
            'balance' => 1200,
            'is_active' => true,
        ]);

        $cardB = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Neon',
            'balance' => 300,
            'is_active' => true,
        ]);

        $gasolina = Category::createCustom('Gasolina');
        CategoryBudget::create([
            'user_id' => $user->id,
            'category' => 'Gasolina',
            'monthly_limit' => 300.00,
            'alert_threshold' => 80,
            'is_active' => true,
        ]);

        // Mês atual: Entradas reais (salário + PIX terceiro)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-sal-cur',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário',
            'amount' => 5000.00,
            'merchant_category' => 'Salary',
            'date' => $month->copy()->addDays(4),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-pix-in',
            'transaction_type' => 'pix',
            'direction' => 'CREDIT',
            'description' => 'PIX recebido amigo',
            'amount' => 400.00,
            'merchant_category' => 'Transfers',
            'date' => $month->copy()->addDays(5),
        ]);

        // Mês atual: Transferência própria (ignorada) e pagamento de fatura (ignorado)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-same-in',
            'transaction_type' => 'pix',
            'direction' => 'CREDIT',
            'description' => 'Transferência própria entrada',
            'amount' => 1000.00,
            'merchant_category' => 'Same person transfer',
            'date' => $month->copy()->addDays(5),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-same-out',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'Transferência própria saída',
            'amount' => -1000.00,
            'merchant_category' => 'Same person transfer',
            'date' => $month->copy()->addDays(5),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-bill-pay-account',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Pagamento de fatura',
            'amount' => -1200.00,
            'merchant_category' => 'Transfers',
            'date' => $month->copy()->addDays(6),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $cardA->id,
            'pluggy_transaction_id' => 'mr-bill-pay-card',
            'transaction_type' => 'credito',
            'direction' => 'CREDIT',
            'description' => 'Pagamento recebido',
            'amount' => -1200.00,
            'merchant_category' => 'Credit card payment',
            'date' => $month->copy()->addDays(6),
        ]);

        // Mês atual: Despesas reais
        $currentBillA = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $cardA->id,
            'pluggy_bill_id' => 'bill-a-cur',
            'due_date' => $month->copy()->addDays(9)->toDateString(),
            'closing_date' => $month->copy()->addDays(2)->toDateString(),
            'total_amount' => 1200.00,
            'status' => 'closed',
        ]);
        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $cardA->id,
            'pluggy_bill_id' => 'bill-a-prev',
            'due_date' => $prevMonth->copy()->addDays(9)->toDateString(),
            'closing_date' => $prevMonth->copy()->addDays(2)->toDateString(),
            'total_amount' => 1000.00,
            'status' => 'closed',
        ]);
        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $cardB->id,
            'pluggy_bill_id' => 'bill-b-cur',
            'due_date' => $month->copy()->addDays(10)->toDateString(),
            'closing_date' => $month->copy()->addDays(3)->toDateString(),
            'total_amount' => 300.00,
            'status' => 'open',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => $currentBillA->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $cardA->id,
            'pluggy_transaction_id' => 'mr-exp-gas',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre',
            'amount' => 350.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $gasolina->slug,
            'date' => $month->copy()->addDays(2),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-exp-eat',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante Bom Sabor',
            'amount' => -250.00,
            'merchant_category' => 'Eating out',
            'date' => $month->copy()->addDays(3),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-exp-pix',
            'transaction_type' => 'pix',
            'direction' => 'DEBIT',
            'description' => 'PIX João',
            'amount' => -150.00,
            'merchant_category' => 'Transfers',
            'date' => $month->copy()->addDays(7),
        ]);

        // Mês atual: Investimentos (conta + API que NÃO deve duplicar)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-inv-in-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Aplicação RDB',
            'amount' => -1500.00,
            'merchant_category' => 'Investments',
            'date' => $month->copy()->addDays(4),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-inv-out-1',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Resgate RDB',
            'amount' => 400.00,
            'merchant_category' => 'Investments',
            'date' => $month->copy()->addDays(8),
        ]);

        $investment = Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-mr-1',
            'name' => 'CDB Nubank 100%',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 12500.00,
            'amount_original' => 11000.00,
            'amount_profit' => 1500.00,
        ]);
        Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-mr-2',
            'name' => 'CDB Resgatado',
            'type' => 'FIXED_INCOME',
            'status' => 'TOTAL_WITHDRAWAL',
            'balance' => 5000.00,
        ]);
        // Duplicata da API de investimentos (deve ser ignorada pois há movimentação na conta)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'pluggy_transaction_id' => 'mr-inv-api-dup',
            'transaction_type' => 'investimento',
            'direction' => 'CREDIT',
            'operation_type' => 'BUY',
            'description' => 'BUY - CDB',
            'amount' => 1500.00,
            'date' => $month->copy()->addDays(4),
        ]);

        // Mês anterior
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-sal-prev',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário anterior',
            'amount' => 4500.00,
            'merchant_category' => 'Salary',
            'date' => $prevMonth->copy()->addDays(4),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'mr-gas-prev',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto anterior',
            'amount' => -200.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => $gasolina->slug,
            'date' => $prevMonth->copy()->addDays(4),
        ]);

        // Dados de outro usuário (não devem vazar)
        $otherAccount = Account::create([
            'user_id' => $otherUser->id,
            'name' => 'Outra Conta',
            'balance' => 99999,
        ]);
        Transaction::create([
            'user_id' => $otherUser->id,
            'account_id' => $otherAccount->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $otherAccount->id,
            'pluggy_transaction_id' => 'mr-other-in',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário outro',
            'amount' => 99999.00,
            'merchant_category' => 'Salary',
            'date' => $month->copy()->addDays(2),
        ]);
        Investment::create([
            'user_id' => $otherUser->id,
            'account_id' => $otherAccount->id,
            'pluggy_investment_id' => 'inv-mr-other',
            'name' => 'CDB Outro',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 88888.00,
        ]);

        $report = app(MonthlyReportService::class)->build($user, $month);

        // Cashflow
        $this->assertSame(5400.0, $report['cashflow']['income']);
        $this->assertSame(4500.0, $report['cashflow']['previous_income']);
        $this->assertSame(900.0, $report['cashflow']['income_diff']);
        $this->assertSame(0.2, $report['cashflow']['income_diff_pct']);

        $this->assertSame(750.0, $report['cashflow']['expense']);
        $this->assertSame(200.0, $report['cashflow']['previous_expense']);
        $this->assertSame(4650.0, $report['cashflow']['net_balance']);

        // Categorias
        $gasItem = collect($report['categories']['items'])->firstWhere('label', 'Gasolina');
        $this->assertNotNull($gasItem);
        $this->assertSame(350.0, $gasItem['total']);
        $this->assertSame(200.0, $gasItem['previous_total']);
        $this->assertSame(150.0, $gasItem['diff']);
        $this->assertSame(0.75, $gasItem['diff_pct']);
        $this->assertSame(300.0, $gasItem['budget_limit']);
        $this->assertSame('Cota estourada', $gasItem['budget_status']);

        // Investimentos
        $this->assertSame('account', $report['investments']['source']);
        $this->assertSame(1500.0, $report['investments']['inflows']);
        $this->assertSame(400.0, $report['investments']['outflows']);
        $this->assertSame(1100.0, $report['investments']['net_balance']);
        $this->assertSame(12500.0, $report['investments']['total_current_value']);
        $this->assertSame(1, $report['investments']['active_assets_count']);

        // Faturas de cartão
        $this->assertSame(1500.0, $report['credit_cards']['total_current']);
        $this->assertSame(1000.0, $report['credit_cards']['total_previous']);
        $this->assertSame(500.0, $report['credit_cards']['total_diff']);
        $this->assertSame(0.5, $report['credit_cards']['total_diff_pct']);

        $neonItem = collect($report['credit_cards']['items'])->firstWhere('card_name', 'Neon');
        $this->assertNotNull($neonItem);
        $this->assertSame(300.0, $neonItem['current_amount']);
        $this->assertSame(0.0, $neonItem['previous_amount']);
        $this->assertNull($neonItem['diff_pct']);

        $platinumItem = collect($report['credit_cards']['items'])->firstWhere('card_name', 'Platinum');
        $this->assertNotNull($platinumItem);
        $this->assertSame(0.2, $platinumItem['diff_pct']);

        // Extrato não deve incluir a duplicata da API de investimentos
        $descriptions = array_column($report['statement'], 'description');
        $this->assertNotContains('BUY - CDB', $descriptions);
        $this->assertContains('Aplicação RDB', $descriptions);
        $this->assertContains('Resgate RDB', $descriptions);
    }

    public function test_falls_back_to_investment_api_transactions_when_no_account_investment_movements_exist(): void
    {
        $month = now()->startOfMonth();
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Corretora',
            'balance' => 500,
        ]);
        $investment = Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-api-1',
            'name' => 'Tesouro Selic',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 8000.00,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'pluggy_transaction_id' => 'api-buy',
            'transaction_type' => 'investimento',
            'direction' => 'CREDIT',
            'operation_type' => 'BUY',
            'description' => 'BUY - Tesouro Selic',
            'amount' => 700.00,
            'date' => $month->copy()->addDays(2),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Investment::class,
            'transactionable_id' => $investment->id,
            'pluggy_transaction_id' => 'api-sell',
            'transaction_type' => 'investimento',
            'direction' => 'DEBIT',
            'operation_type' => 'SELL',
            'description' => 'SELL - Tesouro Selic',
            'amount' => 200.00,
            'date' => $month->copy()->addDays(5),
        ]);

        $report = app(MonthlyReportService::class)->build($user, $month);

        $this->assertSame('investment_api', $report['investments']['source']);
        $this->assertSame(700.0, $report['investments']['inflows']);
        $this->assertSame(200.0, $report['investments']['outflows']);
        $this->assertSame(500.0, $report['investments']['net_balance']);
        $this->assertSame(8000.0, $report['investments']['total_current_value']);
    }

    public function test_exports_valid_multi_sheet_xlsx_readable_with_openspout(): void
    {
        $month = Carbon::create(2026, 12, 1)->startOfMonth();
        $prevMonth = $month->copy()->subMonthNoOverflow();

        $user = User::factory()->create(['name' => 'Marcos Teste']);
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Principal',
            'balance' => 2000,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Cartão XP',
            'balance' => 1100,
            'is_active' => true,
        ]);
        $bill = CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'xp-dec',
            'due_date' => '2026-12-10',
            'closing_date' => '2026-12-03',
            'total_amount' => 1100.00,
            'status' => 'closed',
        ]);
        CreditCardBill::create([
            'user_id' => $user->id,
            'credit_card_id' => $card->id,
            'pluggy_bill_id' => 'xp-nov',
            'due_date' => $prevMonth->copy()->day(10)->toDateString(),
            'closing_date' => $prevMonth->copy()->day(3)->toDateString(),
            'total_amount' => 1000.00,
            'status' => 'closed',
        ]);

        Category::createCustom('Gasolina');

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'xlsx-in',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário',
            'amount' => 6000.00,
            'merchant_category' => 'Salary',
            'date' => '2026-12-05 10:00:00',
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'credit_card_bill_id' => $bill->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'xlsx-gas',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre',
            'amount' => 250.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => '2026-12-02 15:00:00',
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'xlsx-inv-in',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Aplicação CDB',
            'amount' => -1000.00,
            'merchant_category' => 'Investments',
            'date' => '2026-12-06 09:00:00',
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'xlsx-inv-out',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Resgate CDB',
            'amount' => 250.00,
            'merchant_category' => 'Investments',
            'date' => '2026-12-08 09:00:00',
        ]);
        Investment::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_investment_id' => 'inv-xlsx-1',
            'name' => 'CDB XP',
            'type' => 'FIXED_INCOME',
            'status' => 'ACTIVE',
            'balance' => 15000.00,
        ]);

        $path = app(MonthlyReportXlsxExporter::class)->exportToFile($user, $month);

        try {
            $this->assertFileExists($path);

            $reader = new Reader();
            $reader->open($path);

            $sheetsData = [];
            try {
                foreach ($reader->getSheetIterator() as $sheet) {
                    $rows = [];
                    foreach ($sheet->getRowIterator() as $row) {
                        $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
                    }
                    $sheetsData[$sheet->getName()] = $rows;
                }
            } finally {
                $reader->close();
            }

            $this->assertSame(
                ['Resumo do Mês', 'Gastos por Categoria', 'Investimentos', 'Faturas do Cartão', 'Extrato do Mês'],
                array_keys($sheetsData)
            );

            // Aba 1: Resumo do Mês
            $summaryFlat = json_encode($sheetsData['Resumo do Mês'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('6000', $summaryFlat);
            $this->assertStringContainsString('250', $summaryFlat);
            $this->assertStringContainsString('750', $summaryFlat);
            $this->assertStringContainsString('15000', $summaryFlat);
            $this->assertStringContainsString('0.1', $summaryFlat);

            // Aba 2: Gastos por Categoria
            $catFlat = json_encode($sheetsData['Gastos por Categoria'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Gasolina', $catFlat);
            $this->assertStringContainsString('250', $catFlat);

            // Aba 3: Investimentos
            $invFlat = json_encode($sheetsData['Investimentos'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Aplicação CDB', $invFlat);
            $this->assertStringContainsString('Resgate CDB', $invFlat);
            $this->assertStringContainsString('CDB XP', $invFlat);

            // Aba 4: Faturas do Cartão
            $ccFlat = json_encode($sheetsData['Faturas do Cartão'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Cartão XP', $ccFlat);
            $this->assertStringContainsString('1100', $ccFlat);
            $this->assertStringContainsString('1000', $ccFlat);
            $this->assertStringContainsString('0.1', $ccFlat);

            // Aba 5: Extrato do Mês
            $stmtFlat = json_encode($sheetsData['Extrato do Mês'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Salário', $stmtFlat);
            $this->assertStringContainsString('Posto Nobre', $stmtFlat);
        } finally {
            @unlink($path);
        }
    }

    public function test_dashboard_action_downloads_monthly_xlsx_report(): void
    {
        $user = User::factory()->create();
        $month = now()->format('Y-m');

        $this->actingAs($user);

        Livewire::test(Dashboard::class)
            ->callAction('exportMonthlyReport', [
                'reference_month' => $month,
            ])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded("resumo-financeiro-{$month}.xlsx");
    }

    public function test_artisan_command_exports_monthly_report_file(): void
    {
        $user = User::factory()->create();
        $outputPath = storage_path('app/private/reports/test-cli-report.xlsx');

        try {
            $this->artisan('finance:export-monthly-report', [
                'month' => '2026-12',
                '--user' => $user->id,
                '--output' => $outputPath,
            ])->assertExitCode(0);

            $this->assertFileExists($outputPath);

            $reader = new Reader();
            $reader->open($outputPath);
            $sheetNames = [];
            try {
                foreach ($reader->getSheetIterator() as $sheet) {
                    $sheetNames[] = $sheet->getName();
                }
            } finally {
                $reader->close();
            }

            $this->assertCount(5, $sheetNames);
        } finally {
            @unlink($outputPath);
        }
    }
}
