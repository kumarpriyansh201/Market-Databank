<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;

class FrankfurterProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'frankfurter';
    }

    public function fetchQuote(string $symbol, string $currency = 'INR', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        [$base, $quoteCurrency] = $this->parsePair($asset?->provider_symbol ?: $symbol, $currency);
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.frankfurter.dev/v1'), '/');

        // Query a 10-day window so we obtain both the latest ECB reference rate and the prior trading day's rate for change%.
        $start = now('UTC')->subDays(10)->toDateString();
        $response = $this->httpGet("{$baseUrl}/{$start}..", [
            'base' => $base,
            'symbols' => $quoteCurrency,
        ]);

        $payload = $response->json();
        $ratesByDate = is_array($payload['rates'] ?? null) ? $payload['rates'] : [];
        if ($ratesByDate === []) {
            return null;
        }

        ksort($ratesByDate);
        $dates = array_keys($ratesByDate);
        $latestDate = end($dates);
        $latestRate = $this->nullableFloat($ratesByDate[$latestDate][$quoteCurrency] ?? null);
        if ($latestRate === null) {
            return null;
        }

        $previousClose = null;
        if (count($dates) >= 2) {
            $prevDate = $dates[count($dates) - 2];
            $previousClose = $this->nullableFloat($ratesByDate[$prevDate][$quoteCurrency] ?? null);
        }

        $priceChange = $previousClose !== null ? round($latestRate - $previousClose, 6) : null;
        $pctChange = ($previousClose !== null && $previousClose > 0.0)
            ? round((($latestRate - $previousClose) / $previousClose) * 100, 4)
            : null;

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? "{$base}-{$quoteCurrency}",
            assetName: $asset?->name ?? "{$base} / {$quoteCurrency}",
            assetCategory: $asset?->category ?? 'currency',
            exchange: $asset?->exchange ?? 'ECB Reference',
            currency: $quoteCurrency,
            price: $latestRate,
            priceChange: $priceChange,
            percentageChange: $pctChange,
            source: 'Frankfurter (ECB)',
            providerTimestamp: Carbon::parse((string) $latestDate, 'UTC')->endOfDay(),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            open: null,
            high: null,
            low: null,
            previousClose: $previousClose,
            volume: null,
            marketStatus: 'ECB Daily Reference',
            precision: $asset?->precision ?? 4,
            providerKey: $this->providerKey(),
            meta: ['base' => $base, 'reference_date' => $latestDate],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        [$base, $quoteCurrency] = $this->parsePair($asset?->provider_symbol ?: $symbol, $asset?->currency ?? 'INR');
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://api.frankfurter.dev/v1'), '/');

        $days = max(7, min(365, $limit));
        $start = now('UTC')->subDays($days)->toDateString();

        $response = $this->httpGet("{$baseUrl}/{$start}..", [
            'base' => $base,
            'symbols' => $quoteCurrency,
        ]);

        $ratesByDate = $response->json('rates', []);
        if (!is_array($ratesByDate) || $ratesByDate === []) {
            return [];
        }

        ksort($ratesByDate);
        $points = [];
        foreach ($ratesByDate as $date => $row) {
            $value = $this->nullableFloat($row[$quoteCurrency] ?? null);
            if ($value === null) {
                continue;
            }
            $points[] = [
                'date' => (string) $date,
                'observed_at' => Carbon::parse((string) $date, 'UTC')->endOfDay()->toDateTimeString(),
                'open' => null,
                'high' => null,
                'low' => null,
                'close' => $value,
                'volume' => null,
            ];
        }

        return $points;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parsePair(string $raw, string $defaultQuote): array
    {
        $clean = strtoupper(trim($raw));
        if (str_contains($clean, ':')) {
            [$b, $q] = explode(':', $clean, 2);

            return [$b, $q];
        }
        if (str_contains($clean, '-')) {
            [$b, $q] = explode('-', $clean, 2);

            return [$b, $q];
        }

        return [$clean, strtoupper($defaultQuote)];
    }
}
