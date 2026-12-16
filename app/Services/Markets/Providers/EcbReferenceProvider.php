<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use Carbon\Carbon;
use RuntimeException;

/** Direct ECB series only; values are passed through without calculated cross-rates. */
class EcbReferenceProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'ecb_reference';
    }

    public function fetchQuote(string $symbol, string $currency = 'USD', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        [$base, $quote] = $this->parsePair($asset?->provider_symbol ?: $symbol, $currency);
        if ($base !== 'EUR' || !$this->supportedCurrency($quote)) {
            return null;
        }

        $rows = $this->fetchRows($quote, now('UTC')->subDays(14)->toDateString());
        if ($rows === []) {
            return null;
        }
        usort($rows, fn (array $a, array $b) => strcmp($a['TIME_PERIOD'], $b['TIME_PERIOD']));
        $latest = end($rows);

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? "EUR-{$quote}",
            assetName: $asset?->name ?? "Euro / {$quote} (ECB reference)",
            assetCategory: 'currency',
            exchange: 'ECB Reference',
            currency: $quote,
            price: (float) $latest['OBS_VALUE'],
            priceChange: null,
            percentageChange: null,
            source: 'Source: ECB statistics',
            providerTimestamp: Carbon::parse($latest['TIME_PERIOD'], 'UTC')->endOfDay(),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            marketStatus: 'ECB daily reference; information only, not for transaction use',
            precision: $asset?->precision ?? 4,
            providerKey: $this->providerKey(),
            meta: ['reference_date' => $latest['TIME_PERIOD'], 'series' => "EXR.D.{$quote}.EUR.SP00.A", 'unmodified_observation' => true],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        [$base, $quote] = $this->parsePair($asset?->provider_symbol ?: $symbol, $asset?->currency ?? 'USD');
        if ($base !== 'EUR' || !$this->supportedCurrency($quote)) {
            return [];
        }

        $days = max(1, min(366, $limit));
        $rows = $this->fetchRows($quote, now('UTC')->subDays($days)->toDateString());
        $points = [];
        foreach ($rows as $row) {
            $date = Carbon::parse($row['TIME_PERIOD'], 'UTC');
            $points[] = [
                'date' => $date->toDateString(),
                'observed_at' => $date->endOfDay()->toDateTimeString(),
                'open' => null,
                'high' => null,
                'low' => null,
                'close' => (float) $row['OBS_VALUE'],
                'volume' => null,
            ];
        }

        return $points;
    }

    /** @return array<int, array{TIME_PERIOD:string,OBS_VALUE:string}> */
    private function fetchRows(string $currency, string $startDate): array
    {
        $baseUrl = rtrim((string) ($this->configSpec()['base_url'] ?? 'https://data-api.ecb.europa.eu/service'), '/');
        $series = "EXR/D.{$currency}.EUR.SP00.A";
        $response = $this->httpGet("{$baseUrl}/data/{$series}", [
            'format' => 'csvdata',
            'startPeriod' => $startDate,
        ], ['Accept' => 'text/csv']);

        return $this->parseCsvRows($response->body());
    }

    /** @return array<int, array{TIME_PERIOD:string,OBS_VALUE:string}> */
    private function parseCsvRows(string $body): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($body)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $headers = array_map(static fn ($value) => trim((string) $value, " \t\n\r\0\x0B\xef\xbb\xbf\""), str_getcsv(array_shift($lines)));
        $dateIndex = array_search('TIME_PERIOD', $headers, true);
        $valueIndex = array_search('OBS_VALUE', $headers, true);
        if ($dateIndex === false || $valueIndex === false) {
            throw new RuntimeException('ECB CSV response did not contain expected observation columns.');
        }

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $columns = str_getcsv($line);
            $date = trim((string) ($columns[$dateIndex] ?? ''));
            $value = trim((string) ($columns[$valueIndex] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && is_numeric($value)) {
                $rows[] = ['TIME_PERIOD' => $date, 'OBS_VALUE' => $value];
            }
        }

        return $rows;
    }

    private function supportedCurrency(string $currency): bool
    {
        return in_array($currency, ['USD', 'JPY', 'GBP', 'CHF', 'AUD', 'CAD', 'CNY', 'INR', 'KRW', 'SGD', 'HKD', 'NZD', 'SEK', 'NOK', 'DKK', 'ZAR', 'BRL', 'MXN', 'PLN', 'CZK', 'HUF', 'TRY', 'ILS', 'IDR', 'PHP', 'THB', 'MYR', 'ISK', 'RON', 'BGN', 'RUB'], true);
    }

    /** @return array{0:string,1:string} */
    private function parsePair(string $raw, string $defaultQuote): array
    {
        $clean = strtoupper(trim($raw));
        if (str_contains($clean, ':') || str_contains($clean, '-')) {
            return preg_split('/[:-]/', $clean, 2) ?: ['EUR', strtoupper($defaultQuote)];
        }

        return [$clean, strtoupper($defaultQuote)];
    }
}
