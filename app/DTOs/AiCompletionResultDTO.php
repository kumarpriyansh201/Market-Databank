<?php

namespace App\DTOs;

final readonly class AiCompletionResultDTO
{
    /**
     * @param array<int, array{id: string, name: string, arguments: array<string, mixed>}> $toolCalls
     * @param array<string, mixed> $rawMeta
     */
    public function __construct(
        public string $content,
        public array $toolCalls = [],
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?string $finishReason = null,
        public array $rawMeta = [],
    ) {
    }

    public function hasToolCalls(): bool
    {
        return $this->toolCalls !== [];
    }
}
