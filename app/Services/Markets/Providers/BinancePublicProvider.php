<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;

class BinancePublicProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'binance_public';
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $pairSymbol = strtoupper((string) ($asset?->provider_symbol ?: $symbol));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://data-api.binance.vision/api/v3'), '/');

        $response = $this->httpGet("{$baseUrl}/ticker/24hr", [
            'symbol' => $pairSymbol,
        ]);

        $data = $response->json();
        if (!is_array($data)) {
            return null;
        }

        $price = $this->nullableFloat($data['lastPrice'] ?? null);
        if ($price === null) {
            return null;
        }

        $closeTimeMs = $data['closeTime'] ?? null;
        $providerTs = is_numeric($closeTimeMs)
            ? Carbon::createFromTimestampMs((int) $closeTimeMs, 'UTC')
            : now('UTC');

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? $symbol,
            assetName: $asset?->name ?? $pairSymbol,
            assetCategory: $asset?->category ?? 'crypto',
            exchange: $asset?->exchange ?? 'Binance Spot',
            currency: $asset?->currency ?? $currency,
            price: $price,
            priceChange: $this->nullableFloat($data['priceChange'] ?? null),
            percentageChange: $this->nullableFloat($data['priceChangePercent'] ?? null),
            source: 'Binance Public Data',
            providerTimestamp: $providerTs,
            retrievedAt: now(),
            freshnessStatus: 'real_time',
            open: $this->nullableFloat($data['openPrice'] ?? null),
            high: $this->nullableFloat($data['highPrice'] ?? null),
            low: $this->nullableFloat($data['lowPrice'] ?? null),
            previousClose: $this->nullableFloat($data['prevClosePrice'] ?? null),
            volume: $this->nullableFloat($data['volume'] ?? null),
            marketStatus: '24/7 Spot',
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['pair' => $pairSymbol],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        $pairSymbol = strtoupper((string) ($asset?->provider_symbol ?: $symbol));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://data-api.binance.vision/api/v3'), '/');

        $binanceInterval = $interval === '1h' ? '1h' : '1d';
        $boundedLimit = max(2, min(365, $limit));

        $response = $this->httpGet("{$baseUrl}/klines", [
            'symbol' => $pairSymbol,
            'interval' => $binanceInterval,
            'limit' => $boundedLimit,
        ]);

        $rows = $response->json();
        if (!is_array($rows)) {
            return [];
        }

        $points = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) < 6) {
                continue;
            }
            $close = $this->nullableFloat($row[4] ?? null);
            if ($close === null || !is_numeric($row[0] ?? null)) {
                continue;
            }
            $ts = Carbon::createFromTimestampMs((int) $row[0], 'UTC');
            $points[] = [
                'date' => $binanceInterval === '1h' ? $ts->format('Y-m-d H:i') : $ts->toDateString(),
                'observed_at' => $ts->toDateTimeString(),
                'open' => $this->nullableFloat($row[1] ?? null),
                'high' => $this->nullableFloat($row[2] ?? null),
                'low' => $this->nullableFloat($row[3] ?? null),
                'close' => $close,
                'volume' => $this->nullableFloat($row[5] ?? null),
            ];
        }

        return $points;
    }
}
