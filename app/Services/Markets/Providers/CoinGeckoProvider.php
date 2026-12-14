<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;

class CoinGeckoProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'coingecko';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.coingecko.demo_key');
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $coinId = $asset?->metadata['coingecko_id'] ?? strtolower($symbol);
        $vsCurrency = strtolower($asset?->currency ?? $currency);
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.coingecko.com/api/v3'), '/');

        $headers = [];
        if (filled($key = $this->resolveApiKey())) {
            $headers['x-cg-demo-api-key'] = $key;
        }

        $response = $this->httpGet("{$baseUrl}/coins/markets", [
            'vs_currency' => $vsCurrency,
            'ids' => $coinId,
            'price_change_percentage' => '24h',
        ], $headers);

        $rows = $response->json();
        $row = is_array($rows) ? ($rows[0] ?? null) : null;
        if (!is_array($row)) {
            return null;
        }

        $price = $this->nullableFloat($row['current_price'] ?? null);
        if ($price === null) {
            return null;
        }

        $updatedAt = !empty($row['last_updated'])
            ? Carbon::parse((string) $row['last_updated'])->utc()
            : now('UTC');

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? strtoupper($coinId),
            assetName: $asset?->name ?? (string) ($row['name'] ?? $coinId),
            assetCategory: $asset?->category ?? 'crypto',
            exchange: 'CoinGecko Global',
            currency: strtoupper($vsCurrency),
            price: $price,
            priceChange: $this->nullableFloat($row['price_change_24h'] ?? null),
            percentageChange: $this->nullableFloat($row['price_change_percentage_24h'] ?? null),
            source: 'CoinGecko',
            providerTimestamp: $updatedAt,
            retrievedAt: now(),
            freshnessStatus: 'delayed',
            open: null,
            high: $this->nullableFloat($row['high_24h'] ?? null),
            low: $this->nullableFloat($row['low_24h'] ?? null),
            previousClose: null,
            volume: $this->nullableFloat($row['total_volume'] ?? null),
            marketStatus: '24/7 Aggregated',
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['coingecko_id' => $coinId, 'market_cap_rank' => $row['market_cap_rank'] ?? null],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        $coinId = $asset?->metadata['coingecko_id'] ?? strtolower($symbol);
        $vsCurrency = strtolower($asset?->currency ?? 'usd');
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.coingecko.com/api/v3'), '/');

        $headers = [];
        if (filled($key = $this->resolveApiKey())) {
            $headers['x-cg-demo-api-key'] = $key;
        }

        $days = max(1, min(365, $limit));
        $response = $this->httpGet("{$baseUrl}/coins/{$coinId}/market_chart", [
            'vs_currency' => $vsCurrency,
            'days' => $days,
            'interval' => $days > 7 ? 'daily' : null,
        ], $headers);

        $prices = $response->json('prices', []);
        if (!is_array($prices)) {
            return [];
        }

        $points = [];
        foreach ($prices as $point) {
            if (!is_array($point) || count($point) < 2 || !is_numeric($point[0])) {
                continue;
            }
            $close = $this->nullableFloat($point[1]);
            if ($close === null) {
                continue;
            }
            $ts = Carbon::createFromTimestampMs((int) $point[0], 'UTC');
            $points[] = [
                'date' => $ts->toDateString(),
                'observed_at' => $ts->toDateTimeString(),
                'open' => null,
                'high' => null,
                'low' => null,
                'close' => $close,
                'volume' => null,
            ];
        }

        return $points;
    }
}
