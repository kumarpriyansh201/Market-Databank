<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;

class FinnhubProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'finnhub';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.finnhub.key');
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return null;
        }

        $ticker = strtoupper((string) ($asset?->metadata['finnhub_symbol'] ?? ($asset?->provider_symbol ?: $symbol)));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://finnhub.io/api/v1'), '/');

        try {
            $response = $this->httpGet("{$baseUrl}/quote", [
                'symbol' => $ticker,
            ], [
                'X-Finnhub-Token' => $apiKey,
            ]);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 403')) {
                return null;
            }

            throw $e;
        }

        $data = $response->json();
        if (!is_array($data) || !empty($data['error'])) {
            return null;
        }

        // Finnhub returns c=0 when a symbol is unsupported or market has no valid quote.
        $price = $this->nullableFloat($data['c'] ?? null);
        if ($price === null || $price <= 0.0) {
            return null;
        }

        $ts = is_numeric($data['t'] ?? null) && (int) $data['t'] > 0
            ? Carbon::createFromTimestamp((int) $data['t'], 'UTC')
            : now('UTC');

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? $symbol,
            assetName: $asset?->name ?? $ticker,
            assetCategory: $asset?->category ?? 'global_equity',
            exchange: $asset?->exchange ?? 'US Market',
            currency: $asset?->currency ?? $currency,
            price: $price,
            priceChange: $this->nullableFloat($data['d'] ?? null),
            percentageChange: $this->nullableFloat($data['dp'] ?? null),
            source: 'Finnhub',
            providerTimestamp: $ts,
            retrievedAt: now(),
            freshnessStatus: 'real_time',
            open: $this->nullableFloat($data['o'] ?? null),
            high: $this->nullableFloat($data['h'] ?? null),
            low: $this->nullableFloat($data['l'] ?? null),
            previousClose: $this->nullableFloat($data['pc'] ?? null),
            volume: null,
            marketStatus: null,
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['ticker' => $ticker],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        if (!$this->supportsHistory()) {
            return [];
        }

        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return [];
        }

        $ticker = strtoupper((string) ($asset?->provider_symbol ?: $symbol));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://finnhub.io/api/v1'), '/');

        $to = now('UTC')->timestamp;
        $from = now('UTC')->subDays(max(7, min(365, $limit)))->timestamp;

        $response = $this->httpGet("{$baseUrl}/stock/candle", [
            'symbol' => $ticker,
            'resolution' => 'D',
            'from' => $from,
            'to' => $to,
            'token' => $apiKey,
        ]);

        $data = $response->json();
        if (!is_array($data) || ($data['s'] ?? null) !== 'ok') {
            return [];
        }

        $timestamps = $data['t'] ?? [];
        $closes = $data['c'] ?? [];
        $points = [];
        foreach ($timestamps as $i => $unixTs) {
            $close = $this->nullableFloat($closes[$i] ?? null);
            if ($close === null || !is_numeric($unixTs)) {
                continue;
            }
            $ts = Carbon::createFromTimestamp((int) $unixTs, 'UTC');
            $points[] = [
                'date' => $ts->toDateString(),
                'observed_at' => $ts->toDateTimeString(),
                'open' => $this->nullableFloat($data['o'][$i] ?? null),
                'high' => $this->nullableFloat($data['h'][$i] ?? null),
                'low' => $this->nullableFloat($data['l'][$i] ?? null),
                'close' => $close,
                'volume' => $this->nullableFloat($data['v'][$i] ?? null),
            ];
        }

        return $points;
    }
}
