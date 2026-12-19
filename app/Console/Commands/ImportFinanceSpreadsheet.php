<?php

namespace App\Console\Commands;

use App\Models\MonthlyPlanEntry;
use App\Models\RecurringItem;
use App\Models\User;
use Illuminate\Console\Command;
use SimpleXMLElement;
use ZipArchive;

class ImportFinanceSpreadsheet extends Command
{
    protected $signature = 'finance:import-spreadsheet
        {--user= : User ID (defaults to first user)}
        {--path=Finanças.xlsx : Path to xlsx file}
        {--history : Import all monthly sheets as history}';

    protected $description = 'Importa itens fixos e histórico mensal da planilha Finanças.xlsx';

    private const IGNORED_NAMES = [
        'total',
        'pago',
        'não pago',
        'nao pago',
        'investido',
        'investimento acumulado',
        'total investido geral',
        'total geral de despesas',
        'saldo mes anterior',
        'entradas',
        'saídas',
        'saidas',
        'despesas',
        'receitas',
        'descrição',
        'desrição',
        'descricao',
    ];

    public function handle(): int
    {
        $user = $this->resolveUser();

        if ($user === null) {
            $this->error('Nenhum usuário encontrado.');

            return self::FAILURE;
        }

        $pathOption = (string) $this->option('path');
        $fullPath = str_starts_with($pathOption, '/') ? $pathOption : base_path($pathOption);

        if (! is_file($fullPath)) {
            $this->error("Arquivo não encontrado: {$fullPath}");

            return self::FAILURE;
        }

        $sheets = $this->parseWorkbook($fullPath);

        if ($sheets === []) {
            $this->error('Nenhuma aba mensal (MMAA) encontrada na planilha.');

            return self::FAILURE;
        }

        // Latest sheet defines current recurring items
        $latestSheet = end($sheets);
        $recurringCount = $this->importRecurringItems($user, $latestSheet['expenses'], $latestSheet['incomes']);

        $this->info("Itens fixos importados/atualizados (aba {$latestSheet['name']}): {$recurringCount}");

        if ($this->option('history')) {
            $historyCount = 0;

            foreach ($sheets as $sheet) {
                $historyCount += $this->importMonthEntries(
                    $user,
                    $sheet['reference_month'],
                    $sheet['expenses'],
                    $sheet['incomes']
                );
            }

            $this->info("Lançamentos mensais importados no histórico: {$historyCount}");
        }

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $userId = $this->option('user');

        return $userId
            ? User::query()->find($userId)
            : User::query()->orderBy('id')->first();
    }

    /**
     * @return array<int, array{name: string, reference_month: string, expenses: array<int, array<string, mixed>>, incomes: array<int, array<string, mixed>>}>
     */
    private function parseWorkbook(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return [];
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetTargets = $this->readSheetTargets($zip);
            $parsed = [];

            foreach ($sheetTargets as $name => $target) {
                if (! preg_match('/^(\d{2})(\d{2})$/', $name, $matches)) {
                    continue;
                }

                $month = $matches[1];
                $year = '20' . $matches[2];
                $referenceMonth = "{$year}-{$month}";

                $xmlString = $zip->getFromName($target);

                if ($xmlString === false) {
                    continue;
                }

                $rows = $this->extractRows($xmlString, $sharedStrings);
                [$expenses, $incomes] = $this->parseSheetRows($rows);

                $parsed[] = [
                    'name' => $name,
                    'reference_month' => $referenceMonth,
                    'expenses' => $expenses,
                    'incomes' => $incomes,
                ];
            }

            usort($parsed, fn (array $a, array $b): int => strcmp($a['reference_month'], $b['reference_month']));

            return $parsed;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xmlString = $zip->getFromName('xl/sharedStrings.xml');

        if ($xmlString === false) {
            return [];
        }

        $xml = new SimpleXMLElement($xmlString);
        $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $strings = [];

        foreach ($xml->xpath('//m:si') ?: [] as $si) {
            $si->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $parts = [];

            foreach ($si->xpath('.//m:t') ?: [] as $t) {
                $parts[] = (string) $t;
            }

            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function readSheetTargets(ZipArchive $zip): array
    {
        $wbXml = new SimpleXMLElement((string) $zip->getFromName('xl/workbook.xml'));
        $relsXml = new SimpleXMLElement((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));

        $relMap = [];

        foreach ($relsXml->Relationship as $rel) {
            $relMap[(string) $rel['Id']] = 'xl/' . ltrim((string) $rel['Target'], '/');
        }

        $targets = [];

        foreach ($wbXml->sheets->sheet as $sheet) {
            $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string) $attrs['id'];
            $name = (string) $sheet['name'];

            if (isset($relMap[$rid])) {
                $targets[$name] = $relMap[$rid];
            }
        }

        return $targets;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @return array<int, array<string, string>>
     */
    private function extractRows(string $xmlString, array $sharedStrings): array
    {
        $xml = new SimpleXMLElement($xmlString);
        $rows = [];

        foreach ($xml->sheetData->row as $row) {
            $rowIndex = (int) $row['r'];
            $cells = [];

            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $col = preg_replace('/[^A-Z]/', '', $ref);
                $type = (string) $cell['t'];
                $val = isset($cell->v) ? (string) $cell->v : '';

                if ($type === 's' && $val !== '') {
                    $val = $sharedStrings[(int) $val] ?? '';
                }

                $val = trim($val);

                if ($val !== '' && $col !== '') {
                    $cells[$col] = $val;
                }
            }

            if ($cells !== []) {
                $rows[$rowIndex] = $cells;
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function parseSheetRows(array $rows): array
    {
        $isModern = isset($rows[1]['A']) && str_contains(mb_strtolower($rows[1]['A']), 'saída');

        if ($isModern || (isset($rows[2]['A']) && mb_strtolower($rows[2]['A']) === 'despesas')) {
            return $this->parseModernSheet($rows);
        }

        return $this->parseLegacySheet($rows);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function parseModernSheet(array $rows): array
    {
        $expenses = [];
        $incomes = [];

        foreach ($rows as $rowIndex => $cols) {
            if ($rowIndex < 3) {
                continue;
            }

            if (isset($cols['A'], $cols['B']) && $this->isValidItem($cols['A'], $cols['B'])) {
                $statusRaw = mb_strtolower($cols['D'] ?? '');
                $expenses[] = [
                    'name' => $cols['A'],
                    'amount' => round((float) $cols['B'], 2),
                    'due_day' => $this->parseDay($cols['C'] ?? null),
                    'is_paid' => $statusRaw === 'pago' || $statusRaw === '1',
                    'category' => $cols['E'] ?? null,
                ];
            }

            if (isset($cols['G'], $cols['H']) && $this->isValidItem($cols['G'], $cols['H'])) {
                $incomes[] = [
                    'name' => $cols['G'],
                    'amount' => round((float) $cols['H'], 2),
                    'due_day' => $this->parseDay($cols['I'] ?? null),
                    'is_paid' => true,
                    'category' => null,
                ];
            }
        }

        return [$expenses, $incomes];
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function parseLegacySheet(array $rows): array
    {
        $expenses = [];
        $incomes = [];
        $section = 'expenses';

        foreach ($rows as $rowIndex => $cols) {
            if ($rowIndex === 1) {
                continue;
            }

            $nameA = $cols['A'] ?? '';

            if (mb_strtolower($nameA) === 'receitas') {
                $section = 'incomes';

                continue;
            }

            if (mb_strtolower($nameA) === 'total') {
                continue;
            }

            if (isset($cols['A'], $cols['B']) && $this->isValidItem($cols['A'], $cols['B'])) {
                if ($section === 'expenses') {
                    $expenses[] = [
                        'name' => $cols['A'],
                        'amount' => round((float) $cols['B'], 2),
                        'due_day' => $this->parseDay($cols['C'] ?? null),
                        'is_paid' => ($cols['D'] ?? '') === '1' || mb_strtolower($cols['D'] ?? '') === 'pago',
                        'category' => $cols['E'] ?? null,
                    ];
                } else {
                    $incomes[] = [
                        'name' => $cols['A'],
                        'amount' => round((float) $cols['B'], 2),
                        'due_day' => null,
                        'is_paid' => true,
                        'category' => null,
                    ];
                }
            }
        }

        return [$expenses, $incomes];
    }

    private function isValidItem(string $name, string $amount): bool
    {
        $normalized = mb_strtolower(trim($name));

        if ($normalized === '' || in_array($normalized, self::IGNORED_NAMES, true)) {
            return false;
        }

        return is_numeric($amount);
    }

    private function parseDay(?string $raw): ?int
    {
        if ($raw === null || ! is_numeric($raw)) {
            return null;
        }

        $day = (int) round((float) $raw);

        return ($day >= 1 && $day <= 31) ? $day : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $expenses
     * @param  array<int, array<string, mixed>>  $incomes
     */
    private function importRecurringItems(User $user, array $expenses, array $incomes): int
    {
        $count = 0;
        $order = 1;

        foreach ($expenses as $row) {
            RecurringItem::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'type' => RecurringItem::TYPE_EXPENSE,
                    'name' => $row['name'],
                ],
                [
                    'category' => $row['category'],
                    'default_amount' => $row['amount'],
                    'due_day' => $row['due_day'],
                    'is_active' => true,
                    'sort_order' => $order++,
                ]
            );
            $count++;
        }

        foreach ($incomes as $row) {
            RecurringItem::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'type' => RecurringItem::TYPE_INCOME,
                    'name' => $row['name'],
                ],
                [
                    'category' => $row['category'],
                    'default_amount' => $row['amount'],
                    'due_day' => $row['due_day'],
                    'is_active' => true,
                    'sort_order' => $order++,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<int, array<string, mixed>>  $expenses
     * @param  array<int, array<string, mixed>>  $incomes
     */
    private function importMonthEntries(User $user, string $referenceMonth, array $expenses, array $incomes): int
    {
        $recurringByKey = RecurringItem::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn (RecurringItem $item): string => $item->type . '|' . mb_strtolower($item->name));

        $created = 0;

        foreach ([[RecurringItem::TYPE_EXPENSE, $expenses], [RecurringItem::TYPE_INCOME, $incomes]] as [$type, $rows]) {
            foreach ($rows as $row) {
                $key = $type . '|' . mb_strtolower($row['name']);
                $recurring = $recurringByKey->get($key);

                if ($recurring !== null) {
                    $exists = MonthlyPlanEntry::query()
                        ->where('user_id', $user->id)
                        ->where('reference_month', $referenceMonth)
                        ->where('recurring_item_id', $recurring->id)
                        ->exists();
                } else {
                    $exists = MonthlyPlanEntry::query()
                        ->where('user_id', $user->id)
                        ->where('reference_month', $referenceMonth)
                        ->where('type', $type)
                        ->where('name', $row['name'])
                        ->exists();
                }

                if ($exists) {
                    continue;
                }

                MonthlyPlanEntry::create([
                    'user_id' => $user->id,
                    'recurring_item_id' => $recurring?->id,
                    'reference_month' => $referenceMonth,
                    'type' => $type,
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'due_day' => $row['due_day'],
                    'amount' => $row['amount'],
                    'is_paid' => (bool) $row['is_paid'],
                ]);

                $created++;
            }
        }

        return $created;
    }
}
