<?php

namespace App\Contracts;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;

/**
 * Contract for Phase 3 external market data providers (stocks, crypto, commodities, FX, agriculture).
 */
interface MarketFeedProviderInterface
{
    public function providerKey(): string;

    /**
     * @return array<int, string>
     */
    public function supportedCategories(): array;

    public function isConfigured(): bool;

    public function supportsHistory(): bool;

    /**
     * @return array<int, string>
     */
    public function supportedRanges(): array;

    /**
     * @return array<string, mixed>
     */
    public function capabilities(): array;

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO;

    /**
     * @return array<int, array{date: string, observed_at?: string, open: ?float, high: ?float, low: ?float, close: float, volume: ?float}>
     */
    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array;
}
