<?php

namespace App\DTOs;

use Carbon\CarbonInterface;

/**
 * Normalized external quote payload for Phase 3 real-time market integrations.
 * Kept distinct from user-contributed historical `market_data` records.
 */
final readonly class MarketQuoteDTO
{
    public function __construct(
        public string $assetSymbol,
        public string $assetName,
        public string $assetCategory,
        public ?string $exchange,
        public string $currency,
        public ?float $price,
        public ?float $priceChange,
        public ?float $percentageChange,
        public string $source,
        public CarbonInterface $providerTimestamp,
        public CarbonInterface $retrievedAt,
        public string $freshnessStatus = 'latest_available', // real_time, delayed, latest_available, end_of_day, stale, unavailable
        public ?float $open = null,
        public ?float $high = null,
        public ?float $low = null,
        public ?float $previousClose = null,
        public ?float $volume = null,
        public ?string $marketStatus = null,
        public int $precision = 2,
        public ?string $providerKey = null,
        public array $meta = [],
    ) {
    }
}
