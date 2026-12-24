<?php

namespace Tests\Feature;

use App\Actions\SyncPluggyTransactions;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Transactions\Pages\ListTransactions;
use App\Filament\Widgets\MonthlySpendingByTypeChart;
use App\Models\Account;
use App\Models\Category;
use App\Models\CategoryRule;
use App\Models\CreditCard;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CustomCategoriesAndRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_custom_category_with_initial_establishments_and_recategorize_existing_transactions(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta Principal',
            'balance' => 1000,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'name' => 'Cartão',
            'balance' => 0,
            'is_active' => true,
        ]);

        $creditTx = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => CreditCard::class,
            'transactionable_id' => $card->id,
            'pluggy_transaction_id' => 'cc-posto-1',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre Comercio',
            'amount' => 180.50,
            'category' => 'Gas stations',
            'merchant_category' => 'Gas stations',
            'category_slug' => 'gas-stations',
            'date' => now(),
        ]);

        $debitTx = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'db-posto-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra no débito|POSTO NOBRE COMERCIO',
            'amount' => -200.00,
            'category' => 'Groceries',
            'merchant_category' => 'Groceries',
            'category_slug' => 'groceries',
            'date' => now(),
        ]);

        $otherTx = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'db-other-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Supermercado Central',
            'amount' => -90.00,
            'category' => 'Groceries',
            'merchant_category' => 'Groceries',
            'category_slug' => 'groceries',
            'date' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'title' => 'Gasolina',
                'initial_establishments' => ['Posto Nobre'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'slug' => 'gasolina',
            'pluggy_name' => null,
            'title' => 'Gasolina',
        ]);

        $this->assertDatabaseHas('category_rules', [
            'user_id' => $user->id,
            'description_normalized' => 'posto nobre',
            'description_original' => 'Posto Nobre',
            'match_type' => CategoryRule::MATCH_CONTAINS,
            'category_slug' => 'gasolina',
            'merchant_category' => 'Gasolina',
        ]);

        $this->assertSame('gasolina', $creditTx->fresh()->category_slug);
        $this->assertSame('Gasolina', $creditTx->fresh()->merchant_category);
        $this->assertSame('gasolina', $debitTx->fresh()->category_slug);
        $this->assertSame('Gasolina', $debitTx->fresh()->merchant_category);
        $this->assertSame('groceries', $otherTx->fresh()->category_slug);
    }

    public function test_pluggy_sync_applies_contains_and_exact_rules_with_priority(): void
    {
        Cache::forget('pluggy_api_key');

        config([
            'services.pluggy.client_id' => 'test-id',
            'services.pluggy.client_secret' => 'test-secret',
            'services.pluggy.base_url' => 'https://api.pluggy.ai',
        ]);

        Http::fake([
            'https://api.pluggy.ai/auth' => Http::response(['apiKey' => 'fake-key'], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=acc-gas' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-debit-posto',
                        'accountId' => 'acc-gas',
                        'description' => 'Compra no débito|POSTO NOBRE COMERCIO',
                        'amount' => -150.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => 'Groceries',
                        'merchant' => null,
                    ],
                    [
                        'id' => 'tx-merchant-name',
                        'accountId' => 'acc-gas',
                        'description' => 'Compra Cartão',
                        'amount' => -95.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => 'Shopping',
                        'merchant' => ['name' => 'Auto Posto Nobre Ltda'],
                    ],
                ],
                'next' => null,
            ], 200),
            'https://api.pluggy.ai/v2/transactions?accountId=cc-gas' => Http::response([
                'results' => [
                    [
                        'id' => 'tx-cc-posto',
                        'accountId' => 'cc-gas',
                        'description' => 'Posto Nobre Comercio',
                        'amount' => 120.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => 'Gas stations',
                        'merchant' => ['category' => 'Gas stations'],
                    ],
                    [
                        'id' => 'tx-cc-posto-loja',
                        'accountId' => 'cc-gas',
                        'description' => 'Posto Nobre Conveniência',
                        'amount' => 25.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => 'Groceries',
                        'merchant' => null,
                    ],
                    [
                        'id' => 'tx-cc-posto-exact',
                        'accountId' => 'cc-gas',
                        'description' => 'Posto Nobre Cafe',
                        'amount' => 12.00,
                        'currencyCode' => 'BRL',
                        'type' => 'DEBIT',
                        'status' => 'POSTED',
                        'date' => now()->toIso8601String(),
                        'category' => 'Eating out',
                        'merchant' => null,
                    ],
                ],
                'next' => null,
            ], 200),
        ]);

        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'pluggy_account_id' => 'acc-gas',
            'name' => 'Conta',
            'balance' => 1000,
        ]);
        $card = CreditCard::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'pluggy_account_id' => 'cc-gas',
            'name' => 'Cartão',
            'balance' => 0,
            'is_active' => true,
        ]);

        $gasolina = Category::createCustom('Gasolina');
        $conveniencia = Category::createCustom('Conveniência');
        $cafe = Category::createCustom('Café');

        // Contains curta
        CategoryRule::upsertRuleForCategory($user->id, $gasolina, 'Posto Nobre', CategoryRule::MATCH_CONTAINS, false);
        // Contains mais longa deve vencer a curta
        CategoryRule::upsertRuleForCategory($user->id, $conveniencia, 'Posto Nobre Conveniencia', CategoryRule::MATCH_CONTAINS, false);
        // Exact deve vencer qualquer contains
        CategoryRule::upsertRuleForCategory($user->id, $cafe, 'Posto Nobre Cafe', CategoryRule::MATCH_EXACT, false);

        $syncer = app(SyncPluggyTransactions::class);
        $syncer->syncForAccount($account);
        $syncer->syncForCreditCard($card);

        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-debit-posto',
            'category_slug' => 'gasolina',
            'merchant_category' => 'Gasolina',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-merchant-name',
            'category_slug' => 'gasolina',
            'merchant_category' => 'Gasolina',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-cc-posto',
            'category_slug' => 'gasolina',
            'merchant_category' => 'Gasolina',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-cc-posto-loja',
            'category_slug' => 'conveniencia',
            'merchant_category' => 'Conveniência',
        ]);
        $this->assertDatabaseHas('transactions', [
            'pluggy_transaction_id' => 'tx-cc-posto-exact',
            'category_slug' => 'cafe',
            'merchant_category' => 'Café',
        ]);
    }

    public function test_extract_establishment_strips_channel_prefix_and_installments(): void
    {
        $this->assertSame(
            'POSTO NOBRE COMERCIO',
            CategoryRule::extractEstablishment('Compra no débito|POSTO NOBRE COMERCIO')
        );
        $this->assertSame(
            'VIBRA ENERGIA S.A',
            CategoryRule::extractEstablishment('Transferência enviada pelo Pix|VIBRA ENERGIA S.A')
        );
        $this->assertSame(
            'World Tennis',
            CategoryRule::extractEstablishment('World Tennis 4/4')
        );
    }

    public function test_monthly_spending_chart_and_categories_page_show_custom_category_total(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $gasolina = Category::createCustom('Gasolina');

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra no débito|POSTO NOBRE',
            'amount' => -200.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-2',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Shell',
            'amount' => 150.25,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        // Mês anterior (ignorado)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-old',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre',
            'amount' => -500.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now()->subMonth(),
        ]);

        // Entrada (ignorada)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-credit',
            'transaction_type' => 'pix',
            'direction' => 'CREDIT',
            'description' => 'Estorno Posto',
            'amount' => 50.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        // Investimento (ignorado)
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-invest',
            'transaction_type' => 'investimento',
            'direction' => 'DEBIT',
            'description' => 'Aporte',
            'amount' => 1000.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        // Outro usuário (ignorado)
        Transaction::create([
            'user_id' => $otherUser->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'g-other',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto Outro',
            'amount' => -999.00,
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        $this->assertSame(350.25, $gasolina->spentInMonth($user->id));

        $summary = Category::monthlySpendingSummary($user->id);
        $this->assertSame(350.25, $summary['gasolina']['total']);
        $this->assertSame(2, $summary['gasolina']['count']);

        $this->actingAs($user);

        $chart = Livewire::test(MonthlySpendingByTypeChart::class);
        $method = new \ReflectionMethod(MonthlySpendingByTypeChart::class, 'getData');
        $data = $method->invoke($chart->instance());

        $this->assertSame(['Gasolina'], $data['labels']);
        $this->assertSame([350.25], $data['datasets'][0]['data']);

        Livewire::test(ListCategories::class)
            ->assertSee('Gasolina')
            ->assertSee('350,25')
            ->assertSee('2 compras');
    }

    public function test_renaming_and_deleting_custom_category_syncs_and_restores_related_records(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $gasolina = Category::createCustom('Gasolina');
        CategoryRule::upsertRuleForCategory($user->id, $gasolina, 'Posto Nobre', CategoryRule::MATCH_CONTAINS, false);

        $tx = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'ren-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Posto Nobre Comercio',
            'amount' => -120.00,
            'category' => 'Gas stations',
            'merchant_category' => 'Gasolina',
            'category_slug' => 'gasolina',
            'date' => now(),
        ]);

        $gasolina->update(['title' => 'Combustível']);

        $this->assertSame('gasolina', $gasolina->fresh()->slug);
        $this->assertSame('Combustível', $tx->fresh()->merchant_category);
        $this->assertDatabaseHas('category_rules', [
            'user_id' => $user->id,
            'category_slug' => 'gasolina',
            'merchant_category' => 'Combustível',
        ]);

        $gasolina->fresh()->delete();

        $this->assertDatabaseMissing('category_rules', [
            'user_id' => $user->id,
            'category_slug' => 'gasolina',
        ]);
        $this->assertSame('Gas stations', $tx->fresh()->merchant_category);
        $this->assertSame('gas-stations', $tx->fresh()->category_slug);
    }

    public function test_categorize_transaction_action_saves_rule_or_updates_single_transaction(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Conta',
            'balance' => 1000,
        ]);

        $gasolina = Category::createCustom('Gasolina');
        $lazer = Category::createCustom('Lazer');

        $tx1 = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'act-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra no débito|POSTO SHELL CENTRO',
            'amount' => -180.00,
            'category' => 'Shopping',
            'merchant_category' => 'Shopping',
            'category_slug' => 'shopping',
            'date' => now(),
        ]);

        $tx2 = Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'act-2',
            'transaction_type' => 'credito',
            'direction' => 'DEBIT',
            'description' => 'Posto Shell Centro 2/2',
            'amount' => 90.00,
            'category' => 'Gas stations',
            'merchant_category' => 'Gas stations',
            'category_slug' => 'gas-stations',
            'date' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(ListTransactions::class)
            ->callTableAction('categorize', $tx1, [
                'category_slug' => $gasolina->slug,
                'save_rule' => true,
                'pattern' => 'Posto Shell Centro',
                'match_type' => CategoryRule::MATCH_CONTAINS,
                'apply_existing' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('gasolina', $tx1->fresh()->category_slug);
        $this->assertSame('gasolina', $tx2->fresh()->category_slug);
        $this->assertDatabaseHas('category_rules', [
            'user_id' => $user->id,
            'description_normalized' => 'posto shell centro',
            'category_slug' => 'gasolina',
        ]);

        // Agora categoriza somente tx2 sem salvar regra
        Livewire::test(ListTransactions::class)
            ->callTableAction('categorize', $tx2, [
                'category_slug' => $lazer->slug,
                'save_rule' => false,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('lazer', $tx2->fresh()->category_slug);
        $this->assertSame('gasolina', $tx1->fresh()->category_slug);
        $this->assertDatabaseHas('category_rules', [
            'user_id' => $user->id,
            'description_normalized' => 'posto shell centro',
            'category_slug' => 'gasolina',
        ]);
    }

    public function test_transactions_table_uses_custom_account_name_hides_origin_and_orders_amount_before_category(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'user_id' => $user->id,
            'name' => 'Nu Pagamentos S.A. - Instituição de Pagamento',
            'institution' => 'Nubank',
            'balance' => 1000.00,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'transactionable_type' => Account::class,
            'transactionable_id' => $account->id,
            'pluggy_transaction_id' => 'tx-table-layout-1',
            'transaction_type' => 'debito',
            'direction' => 'DEBIT',
            'description' => 'Compra extremamente longa em estabelecimento comercial teste',
            'amount' => -123.45,
            'merchant_category' => 'Eating out',
            'date' => now(),
        ]);

        $response = Livewire::actingAs($user)
            ->test(ListTransactions::class)
            ->assertOk()
            ->assertSee('Nubank')
            ->assertDontSee('Nu Pagamentos S.A. - Instituição de Pagamento')
            ->assertDontSee('Origem');

        $html = $response->html();
        $amountPos = strpos($html, 'Valor');
        $categoryPos = strpos($html, 'Estabelecimento / Categoria');

        $this->assertNotFalse($amountPos);
        $this->assertNotFalse($categoryPos);
        $this->assertLessThan($categoryPos, $amountPos);
    }
}
