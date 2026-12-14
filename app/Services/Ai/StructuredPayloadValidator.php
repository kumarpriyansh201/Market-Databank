<?php

namespace App\Services\Ai;

use App\Services\Markets\UrlSafetyValidator;

class StructuredPayloadValidator
{
    private const ALLOWED_KEYS = [
        'quote_cards',
        'comparison_table',
        'chart',
        'dataset_cards',
        'news_references',
        'statistics_summary',
    ];

    /**
     * Validates and sanitizes structured AI response cards/charts prior to storage or rendering.
     * Any invalid block is dropped cleanly without crashing text rendering.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public static function validate(array $payload): ?array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            if (!in_array($key, self::ALLOWED_KEYS, true) || !is_array($value)) {
                continue;
            }

            $sanitized = match ($key) {
                'quote_cards' => self::validateQuoteCards($value),
                'comparison_table' => self::validateComparisonTable($value),
                'chart' => self::validateChart($value),
                'dataset_cards' => self::validateDatasetCards($value),
                'news_references' => self::validateNewsReferences($value),
                'statistics_summary' => self::validateStatisticsSummary($value),
                default => null,
            };

            if ($sanitized !== null && $sanitized !== []) {
                $clean[$key] = $sanitized;
            }
        }

        return $clean === [] ? null : $clean;
    }

    private static function validateQuoteCards(array $cards): array
    {
        $valid = [];
        foreach (array_slice($cards, 0, 8) as $card) {
            if (!is_array($card) || empty($card['symbol'])) {
                continue;
            }
            $symbol = self::cleanText((string) $card['symbol'], 32);
            $valid[] = [
                'symbol' => $symbol,
                'name' => self::cleanText((string) ($card['name'] ?? $symbol), 120),
                'currency' => self::cleanText((string) ($card['currency'] ?? 'USD'), 10),
                'price' => is_numeric($card['price'] ?? null) ? (float) $card['price'] : null,
                'percentage_change' => is_numeric($card['percentage_change'] ?? null) ? (float) $card['percentage_change'] : null,
                'source' => self::cleanText((string) ($card['source'] ?? 'Unknown'), 80),
                'freshness_label' => self::cleanText((string) ($card['freshness_label'] ?? 'Unavailable'), 40),
                'provider_timestamp' => !empty($card['provider_timestamp']) ? self::cleanText((string) $card['provider_timestamp'], 64) : null,
                'url' => '/markets/' . urlencode($symbol),
            ];
        }

        return $valid;
    }

    private static function validateComparisonTable(array $table): ?array
    {
        $headers = array_values(array_map(fn ($h) => self::cleanText((string) $h, 50), array_slice($table['headers'] ?? [], 0, 8)));
        $rows = [];
        foreach (array_slice($table['rows'] ?? [], 0, 15) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = array_values(array_map(fn ($c) => self::cleanText((string) $c, 80), array_slice($row, 0, 8)));
        }

        if ($headers === [] || $rows === []) {
            return null;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function validateChart(array $chart): ?array
    {
        $labels = $chart['labels'] ?? [];
        $datasets = $chart['datasets'] ?? [];
        if (!is_array($labels) || !is_array($datasets) || count($labels) < 2 || count($datasets) === 0) {
            return null;
        }

        $cleanLabels = array_values(array_map(fn ($l) => self::cleanText((string) $l, 40), array_slice($labels, 0, 120)));
        $cleanDatasets = [];

        foreach (array_slice($datasets, 0, 4) as $ds) {
            if (!is_array($ds) || !is_array($ds['data'] ?? null)) {
                continue;
            }
            $data = array_map(
                fn ($v) => is_numeric($v) ? round((float) $v, 4) : null,
                array_slice($ds['data'], 0, count($cleanLabels))
            );
            $cleanDatasets[] = [
                'label' => self::cleanText((string) ($ds['label'] ?? 'Series'), 60),
                'data' => $data,
            ];
        }

        if ($cleanDatasets === []) {
            return null;
        }

        return [
            'title' => self::cleanText((string) ($chart['title'] ?? 'Verified Historical Series'), 100),
            'unit' => self::cleanText((string) ($chart['unit'] ?? ''), 20),
            'source' => self::cleanText((string) ($chart['source'] ?? ''), 100),
            'labels' => $cleanLabels,
            'datasets' => $cleanDatasets,
        ];
    }

    private static function validateDatasetCards(array $cards): array
    {
        $valid = [];
        foreach (array_slice($cards, 0, 6) as $card) {
            if (!is_array($card) || empty($card['id']) || !is_numeric($card['id'])) {
                continue;
            }
            $id = (int) $card['id'];
            $valid[] = [
                'id' => $id,
                'title' => self::cleanText((string) ($card['title'] ?? "Dataset #{$id}"), 150),
                'category' => self::cleanText((string) ($card['category'] ?? 'Market Data'), 60),
                'source' => self::cleanText((string) ($card['source'] ?? 'Internal Databank'), 100),
                'status' => self::cleanText((string) ($card['status'] ?? 'approved'), 20),
                'data_date' => self::cleanText((string) ($card['data_date'] ?? ''), 30),
                'url' => "/market-data/{$id}",
            ];
        }

        return $valid;
    }

    private static function validateNewsReferences(array $items): array
    {
        $valid = [];
        foreach (array_slice($items, 0, 6) as $item) {
            if (!is_array($item) || empty($item['title'])) {
                continue;
            }
            $url = (string) ($item['url'] ?? '');
            if (!UrlSafetyValidator::isSafeExternalUrl($url)) {
                continue;
            }
            $valid[] = [
                'title' => self::cleanText((string) $item['title'], 200),
                'publisher' => self::cleanText((string) ($item['publisher'] ?? 'Publisher'), 80),
                'published_at' => !empty($item['published_at']) ? self::cleanText((string) $item['published_at'], 64) : null,
                'url' => trim($url),
            ];
        }

        return $valid;
    }

    private static function validateStatisticsSummary(array $stats): ?array
    {
        if (!isset($stats['observation_count']) || !is_numeric($stats['observation_count'])) {
            return null;
        }

        return [
            'scope' => self::cleanText((string) ($stats['scope'] ?? 'Dataset Summary'), 160),
            'observation_count' => (int) $stats['observation_count'],
            'column_count' => isset($stats['column_count']) ? (int) $stats['column_count'] : null,
            'missing_values' => isset($stats['missing_values']) ? (int) $stats['missing_values'] : 0,
            'duplicate_observations' => isset($stats['duplicate_observations']) ? (int) $stats['duplicate_observations'] : 0,
            'price_stats' => is_array($stats['price_stats'] ?? null) ? $stats['price_stats'] : null,
            'percentage_change' => is_numeric($stats['percentage_change'] ?? null) ? (float) $stats['percentage_change'] : null,
            'trend' => self::cleanText((string) ($stats['trend'] ?? 'insufficient_data'), 32),
            'date_range' => is_array($stats['date_range'] ?? null) ? $stats['date_range'] : null,
            'quality_notes' => array_map(fn ($n) => self::cleanText((string) $n, 200), array_slice($stats['quality_notes'] ?? [], 0, 5)),
        ];
    }

    private static function cleanText(string $input, int $maxLength): string
    {
        $stripped = trim(preg_replace('/\s+/', ' ', strip_tags($input)) ?? '');

        return mb_substr($stripped, 0, $maxLength);
    }
}
