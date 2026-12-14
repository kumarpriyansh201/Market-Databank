<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;

class GoldApiProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'gold_api';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.gold_api.key');
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $metalSymbol = strtoupper((string) ($asset?->provider_symbol ?: $symbol));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.gold-api.com'), '/');

        $response = $this->httpGet("{$baseUrl}/price/{$metalSymbol}");
        $data = $response->json();
        if (!is_array($data)) {
            return null;
        }

        $price = $this->nullableFloat($data['price'] ?? null);
        if ($price === null) {
            return null;
        }

        $updatedAt = !empty($data['updatedAt'])
            ? Carbon::parse((string) $data['updatedAt'])->utc()
            : now('UTC');

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? "{$metalSymbol}-USD",
            assetName: $asset?->name ?? (string) ($data['name'] ?? $metalSymbol),
            assetCategory: $asset?->category ?? 'commodity',
            exchange: $asset?->exchange ?? 'Global Spot',
            currency: strtoupper((string) ($data['currency'] ?? $asset?->currency ?? $currency)),
            price: $price,
            priceChange: null, // Spot-only endpoint does not return 24h delta without historical endpoint.
            percentageChange: null,
            source: 'Gold-API Spot',
            providerTimestamp: $updatedAt,
            retrievedAt: now(),
            freshnessStatus: 'real_time',
            open: null,
            high: null,
            low: null,
            previousClose: null,
            volume: null,
            marketStatus: 'Spot Active',
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['metal_symbol' => $metalSymbol],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        // Gold-API's keyless public endpoint does not expose historical OHLC without a separate plan key.
        return [];
    }
}
