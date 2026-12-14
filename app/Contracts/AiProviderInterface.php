<?php

namespace App\Contracts;

use App\DTOs\AiCompletionResultDTO;

interface AiProviderInterface
{
    public function providerKey(): string;

    public function displayName(): string;

    public function modelName(): string;

    public function isConfigured(): bool;

    /**
     * @return array<string, mixed>
     */
    public function capabilities(): array;

    /**
     * @param array<int, array<string, mixed>> $messages
     * @param array<int, array<string, mixed>> $tools
     * @param array<string, mixed> $options
     */
    public function complete(array $messages, array $tools = [], array $options = []): AiCompletionResultDTO;
}
