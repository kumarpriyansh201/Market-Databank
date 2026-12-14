<?php

namespace App\Services\Ai\Providers;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiCompletionResultDTO;
use App\Models\AiProviderStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiCompatibleProvider implements AiProviderInterface
{
    public function __construct(
        private string $key = 'openai',
    ) {
    }

    public function providerKey(): string
    {
        return $this->key;
    }

    public function displayName(): string
    {
        return (string) ($this->spec()['name'] ?? ucfirst($this->key));
    }

    public function modelName(): string
    {
        $dbModel = AiProviderStatus::query()->where('provider_key', $this->key)->value('model_name');

        return (string) ($dbModel ?: ($this->spec()['model'] ?? 'gpt-4o-mini'));
    }

    public function isConfigured(): bool
    {
        if ($this->key === 'ollama') {
            return filled(config('services.ollama.base_url'));
        }

        return filled($this->resolveSecret());
    }

    public function capabilities(): array
    {
        $spec = $this->spec();

        return [
            'provider_key' => $this->key,
            'name' => $this->displayName(),
            'model' => $this->modelName(),
            'configured' => $this->isConfigured(),
            'requires_key' => (bool) ($spec['requires_key'] ?? true),
            'key_env' => $spec['key_env'] ?? null,
            'context_window' => $spec['context_window'] ?? 128000,
            'supports_tools' => (bool) ($spec['supports_tools'] ?? true),
            'supports_structured_output' => (bool) ($spec['supports_structured_output'] ?? true),
            'free_tier_summary' => $spec['free_tier_summary'] ?? null,
            'privacy_summary' => $spec['privacy_summary'] ?? null,
            'registration_url' => $spec['registration_url'] ?? null,
        ];
    }

    public function complete(array $messages, array $tools = [], array $options = []): AiCompletionResultDTO
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException("{$this->displayName()} is not configured.");
        }

        $baseUrl = $this->key === 'ollama'
            ? rtrim((string) config('services.ollama.base_url'), '/') . '/v1'
            : rtrim((string) ($this->spec()['base_url'] ?? 'https://api.openai.com/v1'), '/');

        $formattedMessages = [];
        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'tool_result') {
                $formattedMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($msg['call_id'] ?? $msg['name'] ?? 'call_0'),
                    'content' => json_encode($msg['result'] ?? [], JSON_UNESCAPED_SLASHES),
                ];
                continue;
            }

            if ($role === 'assistant_tool_calls') {
                $formattedMessages[] = [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => array_map(fn (array $tc) => [
                        'id' => $tc['id'],
                        'type' => 'function',
                        'function' => [
                            'name' => $tc['name'],
                            'arguments' => json_encode($tc['arguments'] ?: (object) [], JSON_UNESCAPED_SLASHES),
                        ],
                    ], $msg['tool_calls'] ?? []),
                ];
                continue;
            }

            $formattedMessages[] = [
                'role' => in_array($role, ['system', 'assistant', 'user'], true) ? $role : 'user',
                'content' => (string) ($msg['content'] ?? ''),
            ];
        }

        $payload = [
            'model' => $this->modelName(),
            'messages' => $formattedMessages,
            'max_tokens' => (int) ($options['max_output_tokens'] ?? config('ai.max_output_tokens', 1200)),
            'temperature' => (float) ($options['temperature'] ?? 0.2),
        ];

        if ($tools !== []) {
            $payload['tools'] = array_map(fn (array $tool) => [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                    'parameters' => $tool['parameters'],
                ],
            ], $tools);
            $payload['tool_choice'] = 'auto';
        }

        $headers = ['Content-Type' => 'application/json'];
        if (filled($secret = $this->resolveSecret())) {
            $headers['Authorization'] = "Bearer {$secret}";
        }

        $timeout = max(5, (int) config('ai.http_timeout_seconds', 20));
        $response = Http::timeout($timeout)
            ->connectTimeout(5)
            ->withHeaders($headers)
            ->retry((int) config('ai.retry_attempts', 1), 300, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false)
            ->post("{$baseUrl}/chat/completions", $payload);

        if ($response->status() === 429) {
            throw new RuntimeException("{$this->displayName()} rate limit exceeded (HTTP 429).");
        }

        if (!$response->successful()) {
            $errMsg = (string) $response->json('error.message', "HTTP {$response->status()}");
            throw new RuntimeException($this->sanitizeMessage("{$this->displayName()} error: {$errMsg}"));
        }

        $json = $response->json();
        $choice = $json['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        $toolCalls = [];

        foreach (($message['tool_calls'] ?? []) as $tc) {
            $argsRaw = $tc['function']['arguments'] ?? '{}';
            $decodedArgs = is_string($argsRaw) ? json_decode($argsRaw, true) : $argsRaw;
            $toolCalls[] = [
                'id' => (string) ($tc['id'] ?? 'call_0'),
                'name' => (string) ($tc['function']['name'] ?? ''),
                'arguments' => is_array($decodedArgs) ? $decodedArgs : [],
            ];
        }

        $usage = $json['usage'] ?? [];

        return new AiCompletionResultDTO(
            content: trim((string) ($message['content'] ?? '')),
            toolCalls: $toolCalls,
            promptTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            completionTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            finishReason: $choice['finish_reason'] ?? null,
        );
    }

    private function resolveSecret(): ?string
    {
        return match ($this->key) {
            'openai' => config('services.openai.key'),
            'groq' => config('services.groq.key'),
            default => null,
        };
    }

    private function spec(): array
    {
        return config("ai.providers.{$this->key}", []);
    }

    private function sanitizeMessage(string $message): string
    {
        $secret = $this->resolveSecret();
        if (filled($secret)) {
            $message = str_replace($secret, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 350);
    }
}
