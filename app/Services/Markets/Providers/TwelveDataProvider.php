<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use App\Models\MarketProvider;
use Carbon\Carbon;
use RuntimeException;

class TwelveDataProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'twelve_data';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.twelve_data.key');
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return null;
        }

        $querySymbol = (string) ($asset?->provider_symbol ?: $symbol);
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.twelvedata.com'), '/');

        $response = $this->httpGet("{$baseUrl}/quote", [
            'symbol' => $querySymbol,
            'apikey' => $apiKey,
        ]);

        $data = $response->json();
        if (!is_array($data)) {
            return null;
        }

        if (($data['status'] ?? null) === 'error') {
            $code = (int) ($data['code'] ?? 0);
            if ($code === 429) {
                MarketProvider::query()->where('provider_key', 'twelve_data')->update([
                    'rate_limit_remaining' => 0,
                    'rate_limit_reset_at' => now()->addMinute(),
                ]);
                throw new RuntimeException('Twelve Data minute credit limit reached (code 429).');
            }

            return null;
        }

        $price = $this->nullableFloat($data['close'] ?? $data['price'] ?? null);
        if ($price === null) {
            return null;
        }

        if (is_numeric($data['timestamp'] ?? null) && (int) $data['timestamp'] > 0) {
            $providerTs = Carbon::createFromTimestamp((int) $data['timestamp'], 'UTC');
        } elseif (!empty($data['datetime'])) {
            $providerTs = Carbon::parse((string) $data['datetime'], 'UTC');
        } else {
            $providerTs = now('UTC');
        }

        $isIndian = ($asset?->category === 'indian_equity');
        $isMarketOpen = isset($data['is_market_open']) ? (bool) $data['is_market_open'] : null;

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? $symbol,
            assetName: $asset?->name ?? (string) ($data['name'] ?? $symbol),
            assetCategory: $asset?->category ?? 'global_equity',
            exchange: $data['exchange'] ?? $asset?->exchange,
            currency: (string) ($data['currency'] ?? $asset?->currency ?? $currency),
            price: $price,
            priceChange: $this->nullableFloat($data['change'] ?? null),
            percentageChange: $this->nullableFloat($data['percent_change'] ?? null),
            source: 'Twelve Data',
            providerTimestamp: $providerTs,
            retrievedAt: now(),
            freshnessStatus: $isIndian ? 'end_of_day' : 'delayed',
            open: $this->nullableFloat($data['open'] ?? null),
            high: $this->nullableFloat($data['high'] ?? null),
            low: $this->nullableFloat($data['low'] ?? null),
            previousClose: $this->nullableFloat($data['previous_close'] ?? null),
            volume: $this->nullableFloat($data['volume'] ?? null),
            marketStatus: $isMarketOpen === null ? null : ($isMarketOpen ? 'Open' : 'Closed'),
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: ['provider_symbol' => $querySymbol, 'plan' => 'basic'],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return [];
        }

        $querySymbol = (string) ($asset?->provider_symbol ?: $symbol);
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.twelvedata.com'), '/');

        $response = $this->httpGet("{$baseUrl}/time_series", [
            'symbol' => $querySymbol,
            'interval' => $interval === '1h' ? '1h' : '1day',
            'outputsize' => max(2, min(365, $limit)),
            'apikey' => $apiKey,
        ]);

        $data = $response->json();
        if (!is_array($data) || ($data['status'] ?? null) === 'error' || !is_array($data['values'] ?? null)) {
            return [];
        }

        $points = [];
        foreach (array_reverse($data['values']) as $row) {
            $close = $this->nullableFloat($row['close'] ?? null);
            if ($close === null || empty($row['datetime'])) {
                continue;
            }
            $ts = Carbon::parse((string) $row['datetime'], 'UTC');
            $points[] = [
                'date' => $ts->toDateString(),
                'observed_at' => $ts->toDateTimeString(),
                'open' => $this->nullableFloat($row['open'] ?? null),
                'high' => $this->nullableFloat($row['high'] ?? null),
                'low' => $this->nullableFloat($row['low'] ?? null),
                'close' => $close,
                'volume' => $this->nullableFloat($row['volume'] ?? null),
            ];
        }

        return $points;
    }
}
