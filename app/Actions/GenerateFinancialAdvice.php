<?php

namespace App\Actions;

use App\Models\AiAnalysis;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\FinancialContextBuilder;
use App\Services\Ai\OpenRouterClient;
use Carbon\Carbon;
use RuntimeException;

class GenerateFinancialAdvice
{
    public function __construct(
        private OpenRouterClient $client,
        private FinancialContextBuilder $contextBuilder
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function generate(User $user, array $params): AiAnalysis
    {
        $setting = AiSetting::forUser($user);

        if (! $setting->isConfigured()) {
            throw new RuntimeException('Configure sua API Key do OpenRouter na aba "Conexão OpenRouter" antes de gerar uma análise.');
        }

        $targetMonthRaw = (string) ($params['target_month'] ?? now()->addMonthNoOverflow()->format('Y-m'));
        $targetMonth = Carbon::createFromFormat('Y-m', $targetMonthRaw)->startOfMonth();
        $historyMonths = max(1, min(12, (int) ($params['history_months'] ?? 3)));
        $focusMode = (string) ($params['focus_mode'] ?? AiAnalysis::FOCUS_BALANCED);
        $savingsGoal = filled($params['savings_goal'] ?? null) ? round((float) $params['savings_goal'], 2) : null;
        $customInstructions = filled($params['custom_instructions'] ?? null) ? trim((string) $params['custom_instructions']) : null;
        $model = filled($params['model'] ?? null) ? trim((string) $params['model']) : $setting->effectiveModel();

        $categoryPreferences = collect($params['category_preferences'] ?? [])
            ->filter(fn ($row): bool => is_array($row) && filled($row['category'] ?? null))
            ->map(fn (array $row): array => [
                'category' => trim((string) $row['category']),
                'direction' => (string) ($row['direction'] ?? AiAnalysis::DIRECTION_KEEP),
                'note' => filled($row['note'] ?? null) ? trim((string) $row['note']) : null,
            ])
            ->values()
            ->all();

        $context = $this->contextBuilder->build($user, $targetMonth, $historyMonths);

        $messages = [
            [
                'role' => 'system',
                'content' => $this->systemPrompt(),
            ],
            [
                'role' => 'user',
                'content' => $this->userPrompt(
                    $context,
                    $setting,
                    $focusMode,
                    $savingsGoal,
                    $categoryPreferences,
                    $customInstructions
                ),
            ],
        ];

        $result = $this->client->chat(
            (string) $setting->effectiveApiKey(),
            $model,
            $messages,
            $setting->effectiveBaseUrl()
        );

        return AiAnalysis::create([
            'user_id' => $user->id,
            'target_month' => $targetMonth->format('Y-m'),
            'history_months' => $historyMonths,
            'model' => $result['model'],
            'focus_mode' => $focusMode,
            'savings_goal' => $savingsGoal,
            'category_preferences' => $categoryPreferences,
            'custom_instructions' => $customInstructions,
            'context_snapshot' => $context,
            'response_text' => $result['content'],
            'status' => 'completed',
            'prompt_tokens' => $result['prompt_tokens'],
            'completion_tokens' => $result['completion_tokens'],
        ]);
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
Você é um consultor financeiro pessoal brasileiro objetivo, prático e acolhedor.
Analise o histórico financeiro real do usuário em JSON e responda SEMPRE em Português do Brasil, em Markdown claro e bem organizado.

Regras obrigatórias:
1. Baseie-se estritamente nos números fornecidos no JSON. Nunca invente valores, receitas ou compras que não existam.
2. Considere meses marcados com `"is_partial": true` como meses ainda em andamento (proporcional aos `days_elapsed` de `days_in_month`) antes de afirmar que o gasto caiu ou subiu.
3. Identifique claramente ONDE o usuário está gastando demais: categorias com maior peso, evolução mês a mês e estabelecimentos recorrentes (`top_establishments`).
4. Respeite explicitamente os parâmetros e preferências definidos para o próximo mês (ex.: se o usuário pediu mais lazer, acomode esse aumento no plano e aponte de forma realista de quais categorias cortar para compensar).
5. Formate todos os valores monetários em Reais (`R$ 1.234,56`).

Estruture sua resposta exatamente com estas 4 seções em Markdown:
## 1. Diagnóstico dos Últimos Meses
## 2. Onde Você Está Gastando Demais
## 3. Recomendações Personalizadas para o Próximo Mês
## 4. Plano Prático de Ação
PROMPT;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<int, array{category: string, direction: string, note: ?string}>  $categoryPreferences
     */
    private function userPrompt(
        array $context,
        AiSetting $setting,
        string $focusMode,
        ?float $savingsGoal,
        array $categoryPreferences,
        ?string $customInstructions
    ): string {
        $focusLabel = AiAnalysis::focusModeLabels()[$focusMode] ?? $focusMode;
        $directionLabels = AiAnalysis::directionLabels();

        $lines = [
            "Analise meu histórico financeiro dos últimos {$context['history_months']} meses e monte recomendações para {$context['target_month_label']}.",
            '',
            '### Parâmetros configurados para o próximo mês',
            "- Foco principal: {$focusLabel}",
        ];

        if ($savingsGoal !== null) {
            $lines[] = '- Meta de economia / aporte: R$ '.number_format($savingsGoal, 2, ',', '.');
        }

        if ($categoryPreferences !== []) {
            $lines[] = '- Preferências por categoria:';
            foreach ($categoryPreferences as $pref) {
                $dirLabel = $directionLabels[$pref['direction']] ?? $pref['direction'];
                $noteSuffix = filled($pref['note']) ? " ({$pref['note']})" : '';
                $lines[] = "  - {$pref['category']}: {$dirLabel}{$noteSuffix}";
            }
        }

        if (filled($customInstructions)) {
            $lines[] = "- O que eu quero para o próximo mês (instruções livres): {$customInstructions}";
        }

        if (filled($setting->profile_context)) {
            $lines[] = "- Perfil financeiro fixo: {$setting->profile_context}";
        }

        $lines[] = '';
        $lines[] = '### Dados financeiros reais (JSON)';
        $lines[] = '```json';
        $lines[] = (string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $lines[] = '```';

        return implode("\n", $lines);
    }
}
