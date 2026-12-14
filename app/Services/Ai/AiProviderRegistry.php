<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderInterface;
use App\Models\AiProviderStatus;
use App\Services\Ai\Providers\GeminiAiProvider;
use App\Services\Ai\Providers\OpenAiCompatibleProvider;
use Database\Seeders\AiProviderSeeder;

class AiProviderRegistry
{
    /** @var array<string, AiProviderInterface> */
    private array $providers = [];

    public function __construct(GeminiAiProvider $gemini)
    {
        $this->providers['gemini'] = $gemini;
        $this->providers['openai'] = new OpenAiCompatibleProvider('openai');
        $this->providers['groq'] = new OpenAiCompatibleProvider('groq');
        $this->providers['ollama'] = new OpenAiCompatibleProvider('ollama');
    }

    public function ensureSeeded(): void
    {
        if (AiProviderStatus::query()->count() === 0) {
            (new AiProviderSeeder())->run();
        }
    }

    public function get(string $key): ?AiProviderInterface
    {
        return $this->providers[$key] ?? null;
    }

    /**
     * @return array<string, AiProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    public function resolveActiveKey(): string
    {
        $default = (string) config('ai.default_provider', 'gemini');

        return array_key_exists($default, $this->providers) ? $default : 'gemini';
    }

    public function resolveActive(): AiProviderInterface
    {
        return $this->providers[$this->resolveActiveKey()];
    }

    public function isAiGloballyAvailable(?string $providerKey = null): array
    {
        $this->ensureSeeded();

        if (!config('ai.enabled', true)) {
            return [
                'available' => false,
                'reason' => 'AI Assistant is disabled by server configuration (AI_ENABLED=false).',
                'provider' => $this->resolveActive(),
            ];
        }

        $key = $providerKey ?: $this->resolveActiveKey();
        $provider = $this->get($key) ?? $this->resolveActive();
        $statusRow = AiProviderStatus::query()->where('provider_key', $provider->providerKey())->first();

        if ($statusRow && !$statusRow->is_enabled) {
            return [
                'available' => false,
                'reason' => "{$provider->displayName()} has been disabled by an administrator.",
                'provider' => $provider,
            ];
        }

        if (!$provider->isConfigured()) {
            $envVar = $provider->capabilities()['key_env'] ?? 'API key';

            return [
                'available' => false,
                'reason' => "{$provider->displayName()} is not configured. Add {$envVar} in .env to enable live AI generation.",
                'provider' => $provider,
            ];
        }

        return [
            'available' => true,
            'reason' => null,
            'provider' => $provider,
        ];
    }
}
