<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'api_key',
        'model',
        'base_url',
        'profile_context',
        'last_tested_at',
        'last_test_status',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'last_tested_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forUser(User $user): self
    {
        return self::firstOrNew(
            ['user_id' => $user->id],
            ['model' => (string) config('services.openrouter.model', 'google/gemini-2.5-flash')]
        );
    }

    public function effectiveApiKey(): ?string
    {
        if (filled($this->api_key)) {
            return (string) $this->api_key;
        }

        $envKey = config('services.openrouter.api_key');

        return filled($envKey) ? (string) $envKey : null;
    }

    public function effectiveModel(): string
    {
        return filled($this->model)
            ? (string) $this->model
            : (string) config('services.openrouter.model', 'google/gemini-2.5-flash');
    }

    public function effectiveBaseUrl(): string
    {
        return rtrim((string) ($this->base_url ?: config('services.openrouter.base_url', 'https://openrouter.ai/api/v1')), '/');
    }

    public function isConfigured(): bool
    {
        return filled($this->effectiveApiKey());
    }

    /**
     * @return array<string, string>
     */
    public static function recommendedModels(): array
    {
        return [
            'google/gemini-2.5-flash' => 'Google Gemini 2.5 Flash (Rápido e econômico)',
            'google/gemini-2.5-pro' => 'Google Gemini 2.5 Pro (Análise aprofundada)',
            'openai/gpt-4o-mini' => 'OpenAI GPT-4o Mini (Econômico)',
            'openai/gpt-4.1-mini' => 'OpenAI GPT-4.1 Mini',
            'anthropic/claude-3.5-sonnet' => 'Anthropic Claude 3.5 Sonnet',
            'anthropic/claude-sonnet-4' => 'Anthropic Claude Sonnet 4',
            'deepseek/deepseek-chat-v3-0324:free' => 'DeepSeek V3 (Gratuito no OpenRouter)',
            'meta-llama/llama-3.3-70b-instruct:free' => 'Meta Llama 3.3 70B (Gratuito no OpenRouter)',
        ];
    }
}
