<?php

namespace Tests\Feature;

use App\Actions\GenerateFinancialAdvice;
use App\Filament\Pages\OpenRouterSettings;
use App\Filament\Resources\AiAnalyses\AiAnalysisResource;
use App\Filament\Resources\AiAnalyses\Pages\CreateAiAnalysis;
use App\Filament\Resources\AiAnalyses\Pages\ListAiAnalyses;
use App\Filament\Resources\AiAnalyses\Pages\ViewAiAnalysis;
use App\Models\Account;
use App\Models\AiAnalysis;
use App\Models\AiSetting;
use App\Models\Category;
use App\Models\MonthlyPlanEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\FinancialContextBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class OpenRouterAdvisorTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_save_encrypted_openrouter_settings_and_test_connection(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(OpenRouterSettings::class)
            ->fillForm([
                'api_key' => 'sk-or-v1-secret-test-key',
                'model_preset' => 'google/gemini-2.5-flash',
                'base_url' => 'https://openrouter.ai/api/v1',
                'profile_context' => 'Quero montar reserva de emergência.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $rawKey = DB::table('ai_settings')->where('user_id', $user->id)->value('api_key');
        $this->assertNotNull($rawKey);
        $this->assertNotSame('sk-or-v1-secret-test-key', $rawKey);

        $setting = AiSetting::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('sk-or-v1-secret-test-key', $setting->api_key);
        $this->assertSame('google/gemini-2.5-flash', $setting->model);
        $this->assertSame('Quero montar reserva de emergência.', $setting->profile_context);

        // Salvar novamente sem redigitar a chave deve preservar a chave existente
        Livewire::test(OpenRouterSettings::class)
            ->fillForm([
                'api_key' => '',
                'model_preset' => 'custom',
                'custom_model' => 'openai/gpt-4.1',
                'base_url' => 'https://openrouter.ai/api/v1',
                'profile_context' => 'Objetivo atualizado.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting->refresh();
        $this->assertSame('sk-or-v1-secret-test-key', $setting->api_key);
        $this->assertSame('openai/gpt-4.1', $setting->model);

        // Testar conexão com sucesso (200) e depois com falha (401)
        Http::fake([
            'https://openrouter.ai/api/v1/auth/key' => Http::sequence()
                ->push([
                    'data' => [
                        'label' => 'Minha Chave',
                        'limit' => 10,
                        'usage' => 0.5,
                        'is_free_tier' => false,
                    ],
                ], 200)
                ->push([
                    'error' => ['message' => 'Invalid API key'],
                ], 401),
        ]);

        Livewire::test(OpenRouterSettings::class)
            ->callAction('testConnection');

        $setting->refresh();
        $this->assertSame('ok', $setting->last_test_status);
        $this->assertNotNull($setting->last_tested_at);

        Livewire::test(OpenRouterSettings::class)
            ->callAction('testConnection');

        $setting->refresh();
        $this->assertSame('error', $setting->last_test_status);
    }

    public function test_financial_context_builder_aggregates_last_3_months_establishments_and_next_month_plan(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Principal',
            'balance' => 2500.00,
        ]);

        $targetMonth = now()->startOfMonth()->addMonthNoOverflow();
        $m1 = $targetMonth->copy()->subMonthsNoOverflow(3);
        $m2 = $targetMonth->copy()->subMonthsNoOverflow(2);
        $m3 = $targetMonth->copy()->subMonthNoOverflow(); // mês corrente (parcial)
        $tooOld = $targetMonth->copy()->subMonthsNoOverflow(4);

        Category::ensureForPluggyName('Eating out');

        // Mês -3
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-m1-in',
            'transaction_type' => 'debito',
            'direction' => 'CREDIT',
            'description' => 'Salário',
            'amount' => 6000.00,
            'merchant_category' => 'Salary',
            'date' => $m1->copy()->day(5),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-m1-exp',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra no débito|POSTO NOBRE',
            'amount' => -300.00,
            'merchant_category' => 'Gas stations',
            'date' => $m1->copy()->day(10),
        ]);

        // Mês -2
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-m2-exp',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre',
            'amount' => 300.00,
            'merchant_category' => 'Gas stations',
            'date' => $m2->copy()->day(8),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-m2-eat',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Restaurante Sabor',
            'amount' => 600.00,
            'merchant_category' => 'Eating out',
            'date' => $m2->copy()->day(12),
        ]);

        // Mês -1 (atual -> is_partial = true)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-m3-exp',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra no débito|IFOOD',
            'amount' => -150.00,
            'merchant_category' => 'Food delivery',
            'date' => $m3->copy()->day(min(now()->day, 15)),
        ]);

        // Mês fora da janela de 3 meses (NÃO deve entrar)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-old-exp',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Gasto Antigo',
            'amount' => -9999.00,
            'merchant_category' => 'Shopping',
            'date' => $tooOld->copy()->day(10),
        ]);

        // Outro usuário (NÃO deve vazar)
        Transaction::create([
            'user_id' => $otherUser->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ctx-other-exp',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Gasto Outro',
            'amount' => -8888.00,
            'merchant_category' => 'Shopping',
            'date' => $m2->copy()->day(10),
        ]);

        // Planejamento do próximo mês
        MonthlyPlanEntry::create([
            'user_id' => $user->id,
            'reference_month' => $targetMonth->format('Y-m'),
            'type' => MonthlyPlanEntry::TYPE_EXPENSE,
            'name' => 'Aluguel',
            'category' => 'Casa',
            'amount' => 1500.00,
            'is_active' => true,
        ]);

        $context = app(FinancialContextBuilder::class)->build($user, $targetMonth, 3);

        $this->assertCount(3, $context['months']);
        $this->assertTrue($context['months'][2]['is_partial']);
        $this->assertSame(2000.0, $context['averages']['income']);
        $this->assertSame(450.0, $context['averages']['expense']);

        // Top estabelecimentos agrupa variações de "POSTO NOBRE" / "Posto Nobre"
        $posto = collect($context['top_establishments'])->first(
            fn (array $item): bool => mb_strtolower($item['establishment']) === 'posto nobre'
        );
        $this->assertNotNull($posto);
        $this->assertSame(600.0, $posto['total_period']);
        $this->assertSame(2, $posto['count']);

        // Não inclui gasto antigo nem de outro usuário
        $categories = array_column($context['categories_summary'], 'category');
        $this->assertNotContains('Compras', $categories);

        // Planejamento do próximo mês incluído
        $this->assertSame('monthly_plan', $context['target_month_plan']['source']);
        $this->assertSame(1500.0, $context['target_month_plan']['summary']['expense']);
        $this->assertArrayNotHasKey('budgets', $context);
    }

    public function test_generate_financial_advice_sends_3_month_context_and_custom_parameters_to_openrouter(): void
    {
        $user = User::factory()->create();

        // Sem chave configurada deve lançar exceção amigável
        try {
            app(GenerateFinancialAdvice::class)->generate($user, [
                'target_month' => now()->addMonthNoOverflow()->format('Y-m'),
            ]);
            $this->fail('Esperava RuntimeException sem API Key.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Conexão OpenRouter', $e->getMessage());
        }

        AiSetting::create([
            'user_id' => $user->id,
            'api_key' => 'sk-or-v1-advisor-key',
            'model' => 'google/gemini-2.5-flash',
            'profile_context' => 'Tenho foco em reserva de emergência.',
        ]);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'google/gemini-2.5-flash',
                'choices' => [
                    [
                        'message' => [
                            'content' => "## 1. Diagnóstico dos Últimos Meses\nTudo analisado com foco em mais lazer.",
                        ],
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 450,
                    'completion_tokens' => 180,
                ],
            ], 200),
        ]);

        $targetMonth = now()->addMonthNoOverflow()->format('Y-m');

        $analysis = app(GenerateFinancialAdvice::class)->generate($user, [
            'target_month' => $targetMonth,
            'history_months' => 3,
            'focus_mode' => AiAnalysis::FOCUS_LEISURE,
            'savings_goal' => 800,
            'custom_instructions' => 'Quero mais lazer neste mês por causa de uma viagem curta.',
            'category_preferences' => [
                ['category' => 'Lazer', 'direction' => AiAnalysis::DIRECTION_INCREASE, 'note' => 'até R$ 600'],
            ],
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $userMessage = $body['messages'][1]['content'] ?? '';

            return $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-or-v1-advisor-key')
                && $request->hasHeader('HTTP-Referer')
                && $request->hasHeader('X-Title')
                && $body['model'] === 'google/gemini-2.5-flash'
                && str_contains($userMessage, 'Quero mais lazer neste mês')
                && str_contains($userMessage, 'Lazer: Aumentar (até R$ 600)')
                && str_contains($userMessage, 'R$ 800,00')
                && str_contains($userMessage, 'Tenho foco em reserva de emergência.')
                && str_contains($userMessage, '"history_months": 3');
        });

        $this->assertSame('completed', $analysis->status);
        $this->assertSame(450, $analysis->prompt_tokens);
        $this->assertSame(180, $analysis->completion_tokens);
        $this->assertStringContainsString('Diagnóstico dos Últimos Meses', (string) $analysis->response_text);
        $this->assertIsArray($analysis->context_snapshot);
    }

    public function test_create_ai_analysis_redirects_to_separate_view_page_with_text_suggestion(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        AiSetting::create([
            'user_id' => $user->id,
            'api_key' => 'sk-or-v1-ui-key',
            'model' => 'google/gemini-2.5-flash',
        ]);

        Category::createCustom('Lazer');

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'google/gemini-2.5-flash',
                'choices' => [
                    [
                        'message' => [
                            'content' => "## 1. Diagnóstico dos Últimos Meses\nSugestão personalizada pronta para leitura em tela separada.",
                        ],
                    ],
                ],
                'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 100],
            ], 200),
        ]);

        $this->actingAs($user);
        $targetMonth = now()->addMonthNoOverflow()->format('Y-m');

        $component = Livewire::test(CreateAiAnalysis::class)
            ->fillForm([
                'target_month' => $targetMonth,
                'history_months' => 3,
                'focus_mode' => AiAnalysis::FOCUS_LEISURE,
                'savings_goal' => 500,
                'custom_instructions' => 'Esse mês quero mais lazer.',
                'category_preferences' => [
                    ['category' => 'Lazer', 'direction' => AiAnalysis::DIRECTION_INCREASE, 'note' => 'até R$ 500'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $analysis = AiAnalysis::where('user_id', $user->id)->firstOrFail();

        $component->assertRedirect(AiAnalysisResource::getUrl('view', ['record' => $analysis]));

        Livewire::test(ViewAiAnalysis::class, ['record' => $analysis->getRouteKey()])
            ->assertSee('Sugestão personalizada pronta para leitura em tela separada.')
            ->assertSee('Esse mês quero mais lazer.')
            ->assertSee('Lazer');

        $otherAnalysis = AiAnalysis::create([
            'user_id' => $otherUser->id,
            'target_month' => $targetMonth,
            'history_months' => 3,
            'model' => 'google/gemini-2.5-flash',
            'focus_mode' => AiAnalysis::FOCUS_BALANCED,
            'response_text' => 'Privada de outro usuário',
            'status' => 'completed',
        ]);

        Livewire::test(ListAiAnalyses::class)
            ->assertCanSeeTableRecords([$analysis])
            ->assertCanNotSeeTableRecords([$otherAnalysis]);
    }
}
