<?php

namespace App\Services\Ai;

use App\Models\ImportBatch;
use App\Models\MarketData;
use App\Models\User;
use App\Services\MarketDataSpreadsheetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class DatasetAnalysisService
{
    public function __construct(
        private MarketDataSpreadsheetService $spreadsheetService,
    ) {
    }

    /**
     * Computes deterministic statistics for an authorized MarketData slice or specific record + peers.
     */
    public function analyzeAuthorizedMarketData(User $user, array $filters = []): ?array
    {
        $includeDemo = !empty($filters['include_demo']);
        $query = MarketData::query()->with(['category', 'product', 'location', 'tags']);
        $this->applyAuthorizationScope($query, $user);

        $anchorDataset = null;
        if (!empty($filters['dataset_id'])) {
            $anchorDataset = MarketData::query()->with(['category', 'product', 'location'])->find((int) $filters['dataset_id']);
            if (!$anchorDataset || !$user->can('view', $anchorDataset)) {
                return null;
            }

            if ($anchorDataset->isDemonstration()) {
                $includeDemo = true;
            }

            // Analyze matching authorized series for the same product when analyzing a dataset record.
            $query->where('product_id', $anchorDataset->product_id);
        }

        $demoExcludedCount = 0;
        if (!$includeDemo) {
            $demoExcludedCount = (clone $query)->demonstration()->count();
            $query->excludingDemonstration();
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }
        if (!empty($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['date_from'])) {
            $query->whereDate('data_date', '>=', (string) $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('data_date', '<=', (string) $filters['date_to']);
        }
        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('source', 'like', "%{$term}%")
                    ->orWhereHas('product', fn (Builder $pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        // Bounded query cap (up to 1000 rows for safe deterministic aggregation).
        $rows = $query->orderBy('data_date')->limit(1000)->get();
        if ($rows->isEmpty()) {
            return [
                'scope' => $anchorDataset ? "Dataset #{$anchorDataset->id}" : 'Authorized Market Data Filter',
                'observation_count' => 0,
                'column_count' => 8,
                'missing_values' => 0,
                'duplicate_observations' => 0,
                'price_stats' => null,
                'date_range' => null,
                'percentage_change' => null,
                'trend' => 'insufficient_data',
                'category_distribution' => [],
                'sources' => [],
                'quality_notes' => $demoExcludedCount > 0
                    ? ["Excluded {$demoExcludedCount} demonstration sample record(s) from real analytics (set include_demo=true only when requesting sample examples)."]
                    : ['No non-demonstration authorized observations matched the requested filters.'],
                'demonstration_excluded_count' => $demoExcludedCount,
                'includes_demonstration_data' => $includeDemo,
            ];
        }

        $prices = [];
        $seenKeys = [];
        $duplicates = 0;
        $missingFields = 0;
        $categoryCounts = [];
        $sources = [];

        foreach ($rows as $row) {
            if ($row->price !== null) {
                $prices[] = (float) $row->price;
            } else {
                $missingFields++;
            }

            foreach (['title', 'description', 'source'] as $optField) {
                if (blank($row->{$optField})) {
                    $missingFields++;
                }
            }

            $dupKey = implode('|', [
                $row->product_id,
                $row->location_id,
                $row->data_date?->toDateString() ?? '',
                number_format((float) $row->price, 2, '.', ''),
            ]);
            if (isset($seenKeys[$dupKey])) {
                $duplicates++;
            }
            $seenKeys[$dupKey] = true;

            $catName = $row->category?->name ?? 'Uncategorized';
            $categoryCounts[$catName] = ($categoryCounts[$catName] ?? 0) + 1;

            if (filled($row->source)) {
                $sources[$row->source] = true;
            }
        }

        $priceStats = $this->computeNumericStats($prices);
        $firstPrice = $prices[0] ?? null;
        $lastPrice = $prices !== [] ? $prices[count($prices) - 1] : null;
        $pctChange = ($firstPrice !== null && $lastPrice !== null && $firstPrice > 0.0 && count($prices) >= 2)
            ? round((($lastPrice - $firstPrice) / $firstPrice) * 100, 2)
            : null;

        $trend = match (true) {
            $pctChange === null => 'insufficient_data',
            $pctChange > 1.5 => 'upward',
            $pctChange < -1.5 => 'downward',
            default => 'stable',
        };

        $qualityNotes = [];
        if ($duplicates > 0) {
            $qualityNotes[] = "{$duplicates} duplicate product/location/date/price observation(s) detected.";
        }
        if ($missingFields > 0) {
            $qualityNotes[] = "{$missingFields} optional metadata field(s) (title, description, or source) are empty.";
        }
        if ($qualityNotes === []) {
            $qualityNotes[] = 'All inspected observations contain complete pricing and metadata.';
        }

        if ($demoExcludedCount > 0) {
            $qualityNotes[] = "Excluded {$demoExcludedCount} seeded demonstration sample record(s) so statistics reflect non-demonstration entries only.";
        }
        if ($anchorDataset?->isDemonstration()) {
            $qualityNotes[] = 'This analysis explicitly inspects a seeded demonstration sample record — values are synthetic examples, not live market quotes.';
        }

        return [
            'scope' => $anchorDataset
                ? ($anchorDataset->display_title . ' (Series: ' . ($anchorDataset->product?->name ?? 'Asset') . ')')
                : 'Authorized Market Data Records',
            'anchor_dataset_id' => $anchorDataset?->id,
            'includes_demonstration_data' => $includeDemo,
            'demonstration_excluded_count' => $demoExcludedCount,
            'measurement_unit' => $anchorDataset?->resolvedUnit() ?? $rows->first()->resolvedUnit(),
            'observation_count' => $rows->count(),
            'column_count' => 8,
            'missing_values' => $missingFields,
            'duplicate_observations' => $duplicates,
            'price_stats' => $priceStats,
            'date_range' => [
                'start' => $rows->first()->data_date?->toDateString(),
                'end' => $rows->last()->data_date?->toDateString(),
            ],
            'percentage_change' => $pctChange,
            'trend' => $trend,
            'category_distribution' => $categoryCounts,
            'sources' => array_keys($sources),
            'quality_notes' => $qualityNotes,
        ];
    }

    /**
     * Computes deterministic statistics from a user's privately stored CSV/XLSX ImportBatch.
     * Never exposes raw file contents outside the server boundary.
     */
    public function analyzeAuthorizedImportBatch(User $user, int $batchId): ?array
    {
        $batch = ImportBatch::query()->find($batchId);
        if (!$batch) {
            return null;
        }

        if ($batch->user_id !== $user->id && !$user->isAdmin()) {
            return null;
        }

        if (blank($batch->file_path) || !Storage::disk('local')->exists($batch->file_path)) {
            return [
                'scope' => "Import Batch #{$batch->id} ({$batch->original_filename})",
                'error' => 'Original uploaded spreadsheet file is unavailable in private storage.',
            ];
        }

        $fullPath = Storage::disk('local')->path($batch->file_path);
        $ext = strtolower((string) ($batch->file_type ?: pathinfo($batch->original_filename, PATHINFO_EXTENSION)));
        $parsed = $this->spreadsheetService->parseFile($fullPath, $ext);

        $headers = $parsed['headers'];
        $rows = array_slice($parsed['rows'], 0, MarketDataSpreadsheetService::MAX_IMPORT_ROWS);

        $rowCount = count($rows);
        $colCount = count($headers);
        $missingByCol = array_fill(0, $colCount, 0);
        $numericValuesByCol = array_fill(0, $colCount, []);
        $seenRows = [];
        $duplicateRows = 0;

        foreach ($rows as $row) {
            $sig = implode("\x1F", array_map(fn ($v) => trim((string) $v), $row));
            if (isset($seenRows[$sig])) {
                $duplicateRows++;
            }
            $seenRows[$sig] = true;

            for ($c = 0; $c < $colCount; $c++) {
                $val = trim((string) ($row[$c] ?? ''));
                if ($val === '') {
                    $missingByCol[$c]++;
                } elseif (is_numeric($val)) {
                    $numericValuesByCol[$c][] = (float) $val;
                }
            }
        }

        $columnMissing = [];
        $numericStats = [];
        foreach ($headers as $idx => $header) {
            $label = $header !== '' ? $header : 'Column ' . ($idx + 1);
            if ($missingByCol[$idx] > 0) {
                $columnMissing[$label] = $missingByCol[$idx];
            }
            if (count($numericValuesByCol[$idx]) >= 1) {
                $numericStats[$label] = $this->computeNumericStats($numericValuesByCol[$idx]);
            }
        }

        $totalMissing = array_sum($missingByCol);

        return [
            'scope' => "Uploaded File: {$batch->original_filename} (Batch #{$batch->id})",
            'observation_count' => $rowCount,
            'column_count' => $colCount,
            'headers' => $headers,
            'missing_values' => $totalMissing,
            'missing_by_column' => $columnMissing,
            'duplicate_observations' => $duplicateRows,
            'numeric_columns' => $numericStats,
            'quality_notes' => [
                $totalMissing > 0 ? "{$totalMissing} missing cell(s) found across uploaded columns." : 'Zero missing cells detected.',
                $duplicateRows > 0 ? "{$duplicateRows} duplicate row(s) detected in file." : 'No exact duplicate rows detected.',
            ],
        ];
    }

    /**
     * @param array<int, float> $values
     */
    private function computeNumericStats(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        $sorted = $values;
        sort($sorted, SORT_NUMERIC);
        $count = count($sorted);
        $mid = intdiv($count, 2);
        $median = ($count % 2 === 0)
            ? ($sorted[$mid - 1] + $sorted[$mid]) / 2
            : $sorted[$mid];

        return [
            'count' => $count,
            'min' => round((float) $sorted[0], 4),
            'max' => round((float) $sorted[$count - 1], 4),
            'mean' => round(array_sum($sorted) / $count, 4),
            'median' => round((float) $median, 4),
        ];
    }

    private function applyAuthorizationScope(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('status', '!=', 'draft')
                    ->orWhere('user_id', $user->id);
            });

            return;
        }

        if ($user->isContributor()) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('status', 'approved')
                    ->orWhere('user_id', $user->id);
            });

            return;
        }

        $query->where('status', 'approved');
    }
}
