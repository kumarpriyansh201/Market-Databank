<?php

namespace App\Services\Ai\Providers;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiCompletionResultDTO;
use App\Models\AiProviderStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiAiProvider implements AiProviderInterface
{
    public function providerKey(): string
    {
        return 'gemini';
    }

    public function displayName(): string
    {
        return (string) ($this->spec()['name'] ?? 'Google Gemini API');
    }

    public function modelName(): string
    {
        $dbModel = AiProviderStatus::query()->where('provider_key', 'gemini')->value('model_name');

        return (string) ($dbModel ?: ($this->spec()['model'] ?? 'gemini-3.8-flash'));
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey());
    }

    public function capabilities(): array
    {
        $spec = $this->spec();

        return [
            'provider_key' => $this->providerKey(),
            'name' => $this->displayName(),
            'model' => $this->modelName(),
            'configured' => $this->isConfigured(),
            'requires_key' => true,
            'key_env' => $spec['key_env'] ?? 'GEMINI_API_KEY',
            'context_window' => $spec['context_window'] ?? 1048576,
            'supports_tools' => true,
            'supports_structured_output' => true,
            'free_tier_summary' => $spec['free_tier_summary'] ?? null,
            'privacy_summary' => $spec['privacy_summary'] ?? null,
            'registration_url' => $spec['registration_url'] ?? null,
        ];
    }

    public function complete(array $messages, array $tools = [], array $options = []): AiCompletionResultDTO
    {
        $apiKey = $this->apiKey();
        if (blank($apiKey)) {
            throw new RuntimeException('Google Gemini API key is not configured.');
        }

        $baseUrl = rtrim((string) ($this->spec()['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = $this->modelName();
        $url = "{$baseUrl}/models/{$model}:generateContent";

        $systemParts = [];
        $contents = [];
        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'system') {
                $systemParts[] = ['text' => (string) ($msg['content'] ?? '')];
                continue;
            }

            if ($role === 'tool_result') {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [[
                        'functionResponse' => [
                            'name' => (string) ($msg['name'] ?? 'tool'),
                            'response' => ['result' => $msg['result'] ?? []],
                        ],
                    ]],
                ];
                continue;
            }

            if ($role === 'assistant_tool_calls') {
                if (!empty($msg['raw_parts']) && is_array($msg['raw_parts'])) {
                    $normalizedParts = array_map(function ($part) {
                        if (isset($part['functionCall']) && is_array($part['functionCall'])) {
                            if (!isset($part['functionCall']['args']) || $part['functionCall']['args'] === []) {
                                $part['functionCall']['args'] = (object) [];
                            }
                        }

                        return $part;
                    }, $msg['raw_parts']);
                    $contents[] = ['role' => 'model', 'parts' => $normalizedParts];
                    continue;
                }

                $parts = [];
                foreach (($msg['tool_calls'] ?? []) as $tc) {
                    $fcPart = [
                        'functionCall' => [
                            'name' => $tc['name'],
                            'args' => $tc['arguments'] ?: (object) [],
                        ],
                    ];
                    if (!empty($tc['thought_signature'])) {
                        $fcPart['thoughtSignature'] = $tc['thought_signature'];
                    }
                    $parts[] = $fcPart;
                }
                if ($parts !== []) {
                    $contents[] = ['role' => 'model', 'parts' => $parts];
                }
                continue;
            }

            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) ($msg['content'] ?? '')]],
            ];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'maxOutputTokens' => (int) ($options['max_output_tokens'] ?? config('ai.max_output_tokens', 1200)),
                'temperature' => (float) ($options['temperature'] ?? 0.2),
            ],
        ];

        if ($systemParts !== []) {
            $payload['systemInstruction'] = ['parts' => $systemParts];
        }

        if ($tools !== []) {
            $payload['tools'] = [[
                'functionDeclarations' => array_map(function (array $tool) {
                    return [
                        'name' => $tool['name'],
                        'description' => $tool['description'],
                        'parameters' => $tool['parameters'],
                    ];
                }, $tools),
            ]];

            if (!empty($options['force_text'])) {
                $payload['toolConfig'] = [
                    'functionCallingConfig' => ['mode' => 'NONE'],
                ];
            }
        }

        $timeout = max(5, (int) config('ai.http_timeout_seconds', 30));
        $response = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout(5)
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'x-goog-api-key' => $apiKey, // Never pass keys in URL query strings.
                    ])
                    ->post($url, $payload);

                if ($response->status() !== 503 && $response->status() < 500) {
                    break;
                }
            } catch (ConnectionException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }

            if ($attempt < 2) {
                usleep(900000);
            }
        }

        if ($response->status() === 429) {
            throw new RuntimeException('Gemini API rate limit exceeded (HTTP 429). Please try again shortly.');
        }

        if (!$response->successful()) {
            $errMsg = (string) $response->json('error.message', "HTTP {$response->status()}");
            throw new RuntimeException($this->sanitizeMessage("Gemini API error: {$errMsg}"));
        }

        $json = $response->json();
        $candidate = $json['candidates'][0] ?? [];
        $parts = $candidate['content']['parts'] ?? [];

        $textChunks = [];
        $toolCalls = [];
        foreach ($parts as $idx => $part) {
            if (isset($part['text'])) {
                $textChunks[] = (string) $part['text'];
            }
            if (isset($part['functionCall']) && is_array($part['functionCall'])) {
                $toolCalls[] = [
                    'id' => (string) ($part['functionCall']['id'] ?? ('gemini_call_' . $idx)),
                    'name' => (string) ($part['functionCall']['name'] ?? ''),
                    'arguments' => is_array($part['functionCall']['args'] ?? null) ? $part['functionCall']['args'] : [],
                    'thought_signature' => $part['thoughtSignature'] ?? null,
                ];
            }
        }

        $usage = $json['usageMetadata'] ?? [];

        return new AiCompletionResultDTO(
            content: trim(implode("\n", $textChunks)),
            toolCalls: $toolCalls,
            promptTokens: isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null,
            completionTokens: isset($usage['candidatesTokenCount']) ? (int) $usage['candidatesTokenCount'] : null,
            finishReason: $candidate['finishReason'] ?? null,
            rawMeta: ['raw_parts' => $parts],
        );
    }

    private function apiKey(): ?string
    {
        return config('services.gemini.key');
    }

    private function spec(): array
    {
        return config('ai.providers.gemini', []);
    }

    private function sanitizeMessage(string $message): string
    {
        $key = $this->apiKey();
        if (filled($key)) {
            $message = str_replace($key, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 350);
    }
}
