<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AiAnalyses\AiAnalysisResource;
use App\Models\AiSetting;
use App\Services\Ai\OpenRouterClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Throwable;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class OpenRouterSettings extends Page
{
    protected static ?string $navigationLabel = 'Conexão OpenRouter';

    protected static ?string $title = 'Conexão OpenRouter';

    protected static string|UnitEnum|null $navigationGroup = 'Consultor IA';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?int $navigationSort = 2;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $setting = AiSetting::forUser(auth()->user());
        $model = $setting->effectiveModel();
        $isRecommended = array_key_exists($model, AiSetting::recommendedModels());

        $this->form->fill([
            'api_key' => '',
            'model_preset' => $isRecommended ? $model : 'custom',
            'custom_model' => $isRecommended ? '' : $model,
            'base_url' => $setting->effectiveBaseUrl(),
            'profile_context' => (string) ($setting->profile_context ?? ''),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Credenciais do OpenRouter')
                    ->description(fn (): string => $this->connectionStatusDescription())
                    ->schema([
                        TextInput::make('api_key')
                            ->label('API Key do OpenRouter')
                            ->password()
                            ->revealable()
                            ->placeholder(fn (): string => AiSetting::forUser(auth()->user())->isConfigured()
                                ? 'Chave configurada — preencha apenas para substituir'
                                : 'sk-or-v1-...')
                            ->helperText('Obtenha sua chave em openrouter.ai/keys. A chave é salva criptografada no banco de dados.')
                            ->maxLength(500),
                        Select::make('model_preset')
                            ->label('Modelo de IA')
                            ->options(AiSetting::recommendedModels() + ['custom' => 'Outro modelo (informar ID abaixo)'])
                            ->required()
                            ->live(),
                        TextInput::make('custom_model')
                            ->label('ID do modelo personalizado')
                            ->placeholder('Ex: openai/gpt-4.1, google/gemini-2.5-pro')
                            ->visible(fn (Get $get): bool => $get('model_preset') === 'custom')
                            ->required(fn (Get $get): bool => $get('model_preset') === 'custom')
                            ->maxLength(255),
                        TextInput::make('base_url')
                            ->label('Base URL da API')
                            ->default('https://openrouter.ai/api/v1')
                            ->url()
                            ->required()
                            ->maxLength(255),
                    ])
                    ->columns(2),
                Section::make('Perfil Financeiro Fixo (Opcional)')
                    ->description('Informações gerais que serão enviadas automaticamente junto com o histórico de gastos.')
                    ->schema([
                        Textarea::make('profile_context')
                            ->label('Contexto fixo enviado em todas as análises')
                            ->rows(3)
                            ->placeholder('Ex: Meu objetivo principal é montar reserva de emergência e reduzir gastos no cartão de crédito.')
                            ->maxLength(2000),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Salvar Configurações')
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ])
                            ->alignment(Alignment::Start)
                            ->key('form-actions'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $user = auth()->user();
        $existing = AiSetting::forUser($user);

        $model = ($state['model_preset'] ?? '') === 'custom'
            ? trim((string) ($state['custom_model'] ?? ''))
            : trim((string) ($state['model_preset'] ?? ''));

        $payload = [
            'model' => $model !== '' ? $model : $existing->effectiveModel(),
            'base_url' => rtrim(trim((string) ($state['base_url'] ?? 'https://openrouter.ai/api/v1')), '/'),
            'profile_context' => filled($state['profile_context'] ?? null) ? trim((string) $state['profile_context']) : null,
        ];

        $typedKey = trim((string) ($state['api_key'] ?? ''));
        if ($typedKey !== '') {
            $payload['api_key'] = $typedKey;
        }

        AiSetting::updateOrCreate(
            ['user_id' => $user->id],
            $payload
        );

        $this->data['api_key'] = '';

        Notification::make()
            ->title('Configurações salvas')
            ->body($typedKey !== ''
                ? 'API Key criptografada e preferências do OpenRouter atualizadas.'
                : 'Preferências do OpenRouter atualizadas.')
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Testar Conexão')
                ->icon(Heroicon::OutlinedSignal)
                ->color('info')
                ->action(function (OpenRouterClient $client): void {
                    $setting = AiSetting::forUser(auth()->user());
                    $typedKey = trim((string) ($this->data['api_key'] ?? ''));
                    $apiKey = $typedKey !== '' ? $typedKey : (string) ($setting->effectiveApiKey() ?? '');
                    $baseUrl = rtrim(trim((string) ($this->data['base_url'] ?? $setting->effectiveBaseUrl())), '/');

                    if ($apiKey === '') {
                        Notification::make()
                            ->title('API Key não informada')
                            ->body('Informe e salve sua chave do OpenRouter antes de testar.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $info = $client->testConnection($apiKey, $baseUrl);

                        if ($setting->exists) {
                            $setting->update([
                                'last_tested_at' => now(),
                                'last_test_status' => 'ok',
                            ]);
                        }

                        $label = filled($info['label']) ? " ({$info['label']})" : '';

                        Notification::make()
                            ->title('Conexão bem-sucedida')
                            ->body("Chave válida no OpenRouter{$label}.")
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        if ($setting->exists) {
                            $setting->update([
                                'last_tested_at' => now(),
                                'last_test_status' => 'error',
                            ]);
                        }

                        Notification::make()
                            ->title('Falha na conexão')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('clearApiKey')
                ->label('Remover Chave Salva')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => filled(AiSetting::forUser(auth()->user())->api_key))
                ->action(function (): void {
                    $setting = AiSetting::forUser(auth()->user());
                    $setting->update([
                        'api_key' => null,
                        'last_test_status' => null,
                    ]);

                    Notification::make()
                        ->title('Chave removida')
                        ->body('A API Key salva no banco de dados foi removida.')
                        ->success()
                        ->send();
                }),
            Action::make('goToAnalyses')
                ->label('Ir para Análises')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->url(fn (): string => AiAnalysisResource::getUrl('index')),
        ];
    }

    private function connectionStatusDescription(): string
    {
        $setting = AiSetting::forUser(auth()->user());

        if (filled($setting->api_key)) {
            $base = 'Status: Conectado (chave salva criptografada).';
        } elseif (filled(config('services.openrouter.api_key'))) {
            $base = 'Status: Conectado via variável de ambiente (.env).';
        } else {
            return 'Status: Não configurado. Informe sua API Key do OpenRouter para habilitar as análises.';
        }

        if ($setting->last_tested_at !== null) {
            $statusText = $setting->last_test_status === 'ok' ? 'OK' : 'Falha';

            return "{$base} Último teste: {$statusText} em {$setting->last_tested_at->format('d/m/Y H:i')}.";
        }

        return $base;
    }
}
