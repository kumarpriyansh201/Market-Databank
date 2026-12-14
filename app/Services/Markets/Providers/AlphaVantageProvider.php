<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use App\Models\MarketProvider;
use Carbon\Carbon;
use RuntimeException;

class AlphaVantageProvider extends AbstractHttpMarketProvider
{
    private const COMMODITY_FUNCTIONS = ['WTI', 'BRENT', 'WHEAT', 'COTTON', 'CORN', 'NATURAL_GAS', 'COPPER'];

    public function providerKey(): string
    {
        return 'alpha_vantage';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.alpha_vantage.key');
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return null;
        }

        $querySymbol = strtoupper((string) ($asset?->metadata['alpha_vantage_symbol'] ?? ($asset?->provider_symbol ?: $symbol)));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://www.alphavantage.co'), '/');

        if (in_array($querySymbol, self::COMMODITY_FUNCTIONS, true)) {
            return $this->fetchCommodityQuote($baseUrl, $querySymbol, $apiKey, $asset, $currency);
        }

        $response = $this->httpGet("{$baseUrl}/query", [
            'function' => 'GLOBAL_QUOTE',
            'symbol' => $querySymbol,
            'apikey' => $apiKey,
        ]);

        $payload = $response->json();
        if (!is_array($payload)) {
            return null;
        }

        if ($this->handleErrorPayload($payload) === false) {
            return null;
        }

        $quote = $payload['Global Quote'] ?? null;
        if (!is_array($quote) || $quote === []) {
            return null;
        }

        $price = $this->nullableFloat($quote['05. price'] ?? null);
        if ($price === null) {
            return null;
        }

        $pctRaw = str_replace('%', '', (string) ($quote['10. change percent'] ?? ''));
        $providerTs = !empty($quote['07. latest trading day'])
            ? Carbon::parse((string) $quote['07. latest trading day'], 'UTC')->endOfDay()
            : now('UTC');

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? $symbol,
            assetName: $asset?->name ?? $querySymbol,
            assetCategory: $asset?->category ?? 'global_equity',
            exchange: $asset?->exchange,
            currency: $asset?->currency ?? $currency,
            price: $price,
            priceChange: $this->nullableFloat($quote['09. change'] ?? null),
            percentageChange: $this->nullableFloat($pctRaw),
            source: 'Alpha Vantage',
            providerTimestamp: $providerTs,
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            open: $this->nullableFloat($quote['02. open'] ?? null),
            high: $this->nullableFloat($quote['03. high'] ?? null),
            low: $this->nullableFloat($quote['04. low'] ?? null),
            previousClose: $this->nullableFloat($quote['08. previous close'] ?? null),
            volume: $this->nullableFloat($quote['06. volume'] ?? null),
            marketStatus: null,
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['provider_symbol' => $querySymbol],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return [];
        }

        $querySymbol = strtoupper((string) ($asset?->metadata['alpha_vantage_symbol'] ?? ($asset?->provider_symbol ?: $symbol)));
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://www.alphavantage.co'), '/');

        if (in_array($querySymbol, self::COMMODITY_FUNCTIONS, true)) {
            $response = $this->httpGet("{$baseUrl}/query", [
                'function' => $querySymbol,
                'interval' => 'daily',
                'apikey' => $apiKey,
            ]);

            $payload = $response->json();
            if (!is_array($payload) || $this->handleErrorPayload($payload) === false) {
                return [];
            }

            $series = $payload['data'] ?? [];
            if (!is_array($series)) {
                return [];
            }

            $points = [];
            foreach (array_reverse(array_slice($series, 0, $limit)) as $row) {
                $val = $this->nullableFloat($row['value'] ?? null);
                if ($val === null || empty($row['date'])) {
                    continue;
                }
                $ts = Carbon::parse((string) $row['date'], 'UTC');
                $points[] = [
                    'date' => $ts->toDateString(),
                    'observed_at' => $ts->endOfDay()->toDateTimeString(),
                    'open' => null,
                    'high' => null,
                    'low' => null,
                    'close' => $val,
                    'volume' => null,
                ];
            }

            return $points;
        }

        $response = $this->httpGet("{$baseUrl}/query", [
            'function' => 'TIME_SERIES_DAILY',
            'symbol' => $querySymbol,
            'outputsize' => 'compact',
            'apikey' => $apiKey,
        ]);

        $payload = $response->json();
        if (!is_array($payload) || $this->handleErrorPayload($payload) === false) {
            return [];
        }

        $series = $payload['Time Series (Daily)'] ?? [];
        if (!is_array($series)) {
            return [];
        }

        ksort($series);
        $points = [];
        foreach (array_slice($series, -$limit, null, true) as $date => $row) {
            $close = $this->nullableFloat($row['4. close'] ?? null);
            if ($close === null) {
                continue;
            }
            $ts = Carbon::parse((string) $date, 'UTC');
            $points[] = [
                'date' => $ts->toDateString(),
                'observed_at' => $ts->endOfDay()->toDateTimeString(),
                'open' => $this->nullableFloat($row['1. open'] ?? null),
                'high' => $this->nullableFloat($row['2. high'] ?? null),
                'low' => $this->nullableFloat($row['3. low'] ?? null),
                'close' => $close,
                'volume' => $this->nullableFloat($row['5. volume'] ?? null),
            ];
        }

        return $points;
    }

    private function fetchCommodityQuote(string $baseUrl, string $function, string $apiKey, ?MarketAsset $asset, string $currency): ?MarketQuoteDTO
    {
        $response = $this->httpGet("{$baseUrl}/query", [
            'function' => $function,
            'interval' => 'daily',
            'apikey' => $apiKey,
        ]);

        $payload = $response->json();
        if (!is_array($payload) || $this->handleErrorPayload($payload) === false) {
            return null;
        }

        $rows = $payload['data'] ?? [];
        if (!is_array($rows) || $rows === []) {
            return null;
        }

        $latest = null;
        $previous = null;
        foreach ($rows as $row) {
            $val = $this->nullableFloat($row['value'] ?? null);
            if ($val === null || empty($row['date'])) {
                continue;
            }
            if ($latest === null) {
                $latest = ['date' => (string) $row['date'], 'value' => $val];
            } else {
                $previous = ['date' => (string) $row['date'], 'value' => $val];
                break;
            }
        }

        if ($latest === null) {
            return null;
        }

        $prevVal = $previous['value'] ?? null;
        $change = $prevVal !== null ? round($latest['value'] - $prevVal, 4) : null;
        $pct = ($prevVal !== null && $prevVal > 0) ? round((($latest['value'] - $prevVal) / $prevVal) * 100, 4) : null;

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? $function,
            assetName: $asset?->name ?? (string) $response->json('name', $function),
            assetCategory: $asset?->category ?? 'commodity',
            exchange: $asset?->exchange ?? 'Benchmark',
            currency: $asset?->currency ?? $currency,
            price: $latest['value'],
            priceChange: $change,
            percentageChange: $pct,
            source: 'Alpha Vantage Commodities',
            providerTimestamp: Carbon::parse($latest['date'], 'UTC')->endOfDay(),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            open: null,
            high: null,
            low: null,
            previousClose: $prevVal,
            volume: null,
            marketStatus: (string) $response->json('unit', 'Benchmark'),
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['unit' => $response->json('unit')],
        );
    }

    /**
     * Handles Alpha Vantage HTTP 200 informational rate-limit, premium-plan, and invalid-symbol payloads.
     *
     * @param array<string, mixed> $payload
     */
    private function handleErrorPayload(array $payload): bool
    {
        $notice = trim((string) ($payload['Note'] ?? $payload['Information'] ?? ''));
        if ($notice !== '') {
            $lower = strtolower($notice);
            if (
                str_contains($lower, 'rate limit')
                || str_contains($lower, '25 requests')
                || str_contains($lower, 'frequency')
                || str_contains($lower, 'call volume')
            ) {
                MarketProvider::query()->where('provider_key', $this->providerKey())->update([
                    'rate_limit_remaining' => 0,
                    'rate_limit_reset_at' => now()->endOfDay(),
                ]);

                throw new RuntimeException('Provider alpha_vantage rate limit reached (25 requests/day or 5/min).');
            }

            if (str_contains($lower, 'premium')) {
                return false;
            }
        }

        if (!empty($payload['Error Message'])) {
            return false;
        }

        return true;
    }
}
