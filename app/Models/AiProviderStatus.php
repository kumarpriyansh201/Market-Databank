<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProviderStatus extends Model
{
    protected $fillable = [
        'provider_key',
        'name',
        'is_enabled',
        'model_name',
        'request_count',
        'prompt_tokens_total',
        'completion_tokens_total',
        'last_success_at',
        'last_error_at',
        'last_error',
        'rate_limit_remaining',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'request_count' => 'integer',
        'prompt_tokens_total' => 'integer',
        'completion_tokens_total' => 'integer',
        'last_success_at' => 'datetime',
        'last_error_at' => 'datetime',
        'rate_limit_remaining' => 'integer',
    ];

    public function configSpec(): array
    {
        return config("ai.providers.{$this->provider_key}", []);
    }

    public function isConfigured(): bool
    {
        return match ($this->provider_key) {
            'gemini' => filled(config('services.gemini.key')),
            'openai' => filled(config('services.openai.key')),
            'groq' => filled(config('services.groq.key')),
            'ollama' => filled(config('services.ollama.base_url')),
            default => false,
        };
    }

    public function effectiveModel(): string
    {
        return (string) ($this->model_name ?: ($this->configSpec()['model'] ?? 'unknown'));
    }
}
