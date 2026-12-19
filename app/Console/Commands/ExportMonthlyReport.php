<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Reports\MonthlyReportXlsxExporter;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ExportMonthlyReport extends Command
{
    protected $signature = 'finance:export-monthly-report
        {month? : Mês no formato YYYY-MM (padrão: mês atual)}
        {--user= : ID do usuário (padrão: primeiro usuário)}
        {--output= : Caminho do arquivo .xlsx de saída}';

    protected $description = 'Exporta o relatório financeiro mensal em planilha XLSX com múltiplas abas';

    public function handle(MonthlyReportXlsxExporter $exporter): int
    {
        $user = $this->resolveUser();

        if ($user === null) {
            $this->error('Nenhum usuário encontrado.');

            return self::FAILURE;
        }

        $monthOption = (string) ($this->argument('month') ?: now()->format('Y-m'));

        if (! preg_match('/^\d{4}-\d{2}$/', $monthOption)) {
            $this->error("Formato de mês inválido: {$monthOption}. Use YYYY-MM.");

            return self::FAILURE;
        }

        $month = Carbon::createFromFormat('Y-m', $monthOption)->startOfMonth();

        if ($month->format('Y-m') !== $monthOption) {
            $this->error("Mês inválido: {$monthOption}. Use YYYY-MM.");

            return self::FAILURE;
        }

        $outputOption = $this->option('output');
        $outputPath = null;

        if (is_string($outputOption) && trim($outputOption) !== '') {
            $outputPath = str_starts_with($outputOption, '/')
                ? $outputOption
                : base_path($outputOption);
        }

        $path = $exporter->exportToFile($user, $month, $outputPath);

        $this->info("Relatório exportado com sucesso: {$path}");

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $userId = $this->option('user');

        return $userId
            ? User::query()->find($userId)
            : User::query()->orderBy('id')->first();
    }
}
