<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MarketDataSpreadsheetService
{
    public const MAX_IMPORT_ROWS = 1000;
    public const MAX_FILE_SIZE_KB = 5120;

    public const TARGET_FIELDS = [
        'title' => 'Dataset Title',
        'description' => 'Description',
        'product' => 'Product (Name or ID) *',
        'category' => 'Category (Name or ID)',
        'location' => 'Location (Name or ID) *',
        'price' => 'Price *',
        'min_price' => 'Min Price',
        'max_price' => 'Max Price',
        'demand_level' => 'Demand Level (1-5) *',
        'supply_level' => 'Supply Level (1-5) *',
        'data_date' => 'Data Date (YYYY-MM-DD) *',
        'source' => 'Source',
        'source_url' => 'Source URL',
        'notes' => 'Notes',
        'tags' => 'Tags (comma-separated)',
    ];

    public const REQUIRED_FIELDS = ['product', 'location', 'price', 'demand_level', 'supply_level', 'data_date'];

    /**
     * Prevent spreadsheet formula injection (CWE-1236) on exported string values.
     */
    public static function sanitizeCell(mixed $value): string|int|float|bool|null
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        // Allow negative numeric strings like "-12.50" while neutralizing formulas starting with =, +, -, @, tab, CR.
        if (preg_match('/^-[0-9]+(\.[0-9]+)?$/', $str)) {
            return $str;
        }

        if (preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Parse CSV or XLSX file into headers and indexed data rows.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    public function parseFile(string $fullPath, string $extension): array
    {
        $ext = strtolower($extension);
        if (!in_array($ext, ['csv', 'xlsx'], true)) {
            throw new \InvalidArgumentException('Only CSV and XLSX files are supported.');
        }

        $reader = $ext === 'xlsx' ? new XlsxReader() : new CsvReader();

        try {
            $reader->open($fullPath);
            $headers = [];
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                    $cells = array_map(function ($cellValue) {
                        if ($cellValue instanceof DateTimeInterface) {
                            return $cellValue->format('Y-m-d');
                        }
                        if (is_bool($cellValue)) {
                            return $cellValue ? '1' : '0';
                        }

                        return trim((string) ($cellValue ?? ''));
                    }, $row->toArray());

                    // Skip completely blank trailing/leading lines
                    $nonEmpty = array_filter($cells, fn ($v) => $v !== '');
                    if (empty($nonEmpty)) {
                        continue;
                    }

                    if (empty($headers)) {
                        $headers = array_values($cells);
                        continue;
                    }

                    if (count($rows) >= self::MAX_IMPORT_ROWS) {
                        throw new \RuntimeException('File exceeds maximum allowed limit of ' . self::MAX_IMPORT_ROWS . ' data rows.');
                    }

                    $rows[] = array_values($cells);
                }
                break; // First worksheet only
            }
        } catch (Throwable $e) {
            throw new \RuntimeException($e->getMessage() ?: 'Unable to parse spreadsheet file.');
        } finally {
            try {
                $reader->close();
            } catch (Throwable) {
                // Ignore close errors if reader failed to open
            }
        }

        if (empty($headers)) {
            throw new \RuntimeException('The uploaded file is empty or missing a header row.');
        }

        if (empty($rows)) {
            throw new \RuntimeException('The uploaded file contains headers but no data rows.');
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * Suggest mapping from target fields to 0-based header column indices.
     *
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    public function suggestColumnMapping(array $headers): array
    {
        $aliases = [
            'title' => ['title', 'dataset_title', 'name'],
            'description' => ['description', 'summary', 'details'],
            'product' => ['product', 'product_name', 'product_id', 'asset', 'commodity'],
            'category' => ['category', 'category_name', 'category_id'],
            'location' => ['location', 'location_name', 'location_id', 'city', 'market', 'region'],
            'price' => ['price', 'value', 'rate', 'avg_price'],
            'min_price' => ['min_price', 'min', 'low_price'],
            'max_price' => ['max_price', 'max', 'high_price'],
            'demand_level' => ['demand_level', 'demand'],
            'supply_level' => ['supply_level', 'supply'],
            'data_date' => ['data_date', 'date', 'recorded_at', 'logged_at'],
            'source' => ['source', 'attribution', 'provider'],
            'source_url' => ['source_url', 'url', 'link'],
            'notes' => ['notes', 'note', 'remarks', 'comment'],
            'tags' => ['tags', 'tag', 'keywords'],
        ];

        $normalizedHeaders = [];
        foreach ($headers as $idx => $h) {
            $normalizedHeaders[$idx] = Str::snake(strtolower(trim($h)));
        }

        $mapping = [];
        foreach (array_keys(self::TARGET_FIELDS) as $field) {
            $mapping[$field] = null;
            foreach ($normalizedHeaders as $idx => $normHeader) {
                if (in_array($normHeader, $aliases[$field] ?? [$field], true)) {
                    $mapping[$field] = $idx;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Validate mapped rows, detect intra-file and database duplicates, and return preview summary.
     *
     * @return array{
     *     missing_mappings: array<int, string>,
     *     valid_rows: array<int, array<string, mixed>>,
     *     duplicate_rows: array<int, array<string, mixed>>,
     *     invalid_rows: array<int, array<string, mixed>>,
     *     preview_rows: array<int, array<string, mixed>>
     * }
     */
    public function evaluateRows(array $headers, array $rawRows, array $columnMap): array
    {
        $missingMappings = [];
        foreach (self::REQUIRED_FIELDS as $req) {
            if (!isset($columnMap[$req]) || $columnMap[$req] === '' || $columnMap[$req] === null) {
                $missingMappings[] = self::TARGET_FIELDS[$req];
            }
        }

        if (!empty($missingMappings)) {
            return [
                'missing_mappings' => $missingMappings,
                'valid_rows' => [],
                'duplicate_rows' => [],
                'invalid_rows' => [],
                'preview_rows' => [],
            ];
        }

        $productsById = Product::where('is_active', true)->get()->keyBy('id');
        $productsByName = $productsById->keyBy(fn ($p) => strtolower(trim($p->name)));

        $categoriesById = Category::where('is_active', true)->get()->keyBy('id');
        $categoriesByName = $categoriesById->keyBy(fn ($c) => strtolower(trim($c->name)));

        $locationsById = Location::all()->keyBy('id');
        $locationsByName = $locationsById->keyBy(fn ($l) => strtolower(trim($l->name)));

        // Preload existing keys for fast duplicate detection without N+1 queries
        $existingKeys = MarketData::query()
            ->select('product_id', 'location_id', 'data_date', 'price')
            ->get()
            ->mapWithKeys(function ($m) {
                $dateStr = $m->data_date ? $m->data_date->format('Y-m-d') : '';
                $key = $m->product_id . '|' . $m->location_id . '|' . $dateStr . '|' . number_format((float) $m->price, 2, '.', '');

                return [$key => true];
            })
            ->all();

        $seenInFile = [];
        $validRows = [];
        $duplicateRows = [];
        $invalidRows = [];
        $previewRows = [];

        foreach ($rawRows as $index => $cells) {
            $rowNumber = $index + 2; // 1-indexed spreadsheet line including header
            $extract = function (string $field) use ($columnMap, $cells): ?string {
                $colIdx = $columnMap[$field] ?? null;
                if ($colIdx === null || $colIdx === '') {
                    return null;
                }
                $val = $cells[(int) $colIdx] ?? null;

                return $val !== null ? trim((string) $val) : null;
            };

            $errors = [];

            $rawProduct = $extract('product');
            $product = null;
            if ($rawProduct === null || $rawProduct === '') {
                $errors[] = 'Product is required.';
            } elseif (ctype_digit($rawProduct)) {
                $product = $productsById->get((int) $rawProduct);
            } else {
                $product = $productsByName->get(strtolower($rawProduct));
            }
            if ($rawProduct !== null && $rawProduct !== '' && !$product) {
                $errors[] = "Unknown or inactive product '{$rawProduct}'.";
            }

            $rawCategory = $extract('category');
            $category = null;
            if ($rawCategory !== null && $rawCategory !== '') {
                $category = ctype_digit($rawCategory)
                    ? $categoriesById->get((int) $rawCategory)
                    : $categoriesByName->get(strtolower($rawCategory));
                if (!$category) {
                    $errors[] = "Unknown or inactive category '{$rawCategory}'.";
                }
            } elseif ($product) {
                $category = $categoriesById->get($product->category_id);
            }
            if (!$category && empty($errors)) {
                $errors[] = 'Category could not be resolved.';
            }

            $rawLocation = $extract('location');
            $location = null;
            if ($rawLocation === null || $rawLocation === '') {
                $errors[] = 'Location is required.';
            } elseif (ctype_digit($rawLocation)) {
                $location = $locationsById->get((int) $rawLocation);
            } else {
                $location = $locationsByName->get(strtolower($rawLocation));
            }
            if ($rawLocation !== null && $rawLocation !== '' && !$location) {
                $errors[] = "Unknown location '{$rawLocation}'.";
            }

            $rawPrice = $extract('price');
            $price = null;
            if ($rawPrice === null || $rawPrice === '' || !is_numeric($rawPrice) || (float) $rawPrice < 0) {
                $errors[] = 'Price must be a non-negative number.';
            } else {
                $price = round((float) $rawPrice, 2);
            }

            $rawMinPrice = $extract('min_price');
            $minPrice = null;
            if ($rawMinPrice !== null && $rawMinPrice !== '') {
                if (!is_numeric($rawMinPrice) || (float) $rawMinPrice < 0) {
                    $errors[] = 'Min price must be a non-negative number.';
                } else {
                    $minPrice = round((float) $rawMinPrice, 2);
                    if ($price !== null && $minPrice > $price) {
                        $errors[] = 'Min price cannot exceed price.';
                    }
                }
            }

            $rawMaxPrice = $extract('max_price');
            $maxPrice = null;
            if ($rawMaxPrice !== null && $rawMaxPrice !== '') {
                if (!is_numeric($rawMaxPrice) || (float) $rawMaxPrice < 0) {
                    $errors[] = 'Max price must be a non-negative number.';
                } else {
                    $maxPrice = round((float) $rawMaxPrice, 2);
                    if ($price !== null && $maxPrice < $price) {
                        $errors[] = 'Max price cannot be less than price.';
                    }
                    if ($minPrice !== null && $minPrice > $maxPrice) {
                        $errors[] = 'Max price must be >= min price.';
                    }
                }
            }

            $rawDemand = $extract('demand_level');
            $demand = filter_var($rawDemand, FILTER_VALIDATE_INT);
            if ($demand === false || $demand < 1 || $demand > 5) {
                $errors[] = 'Demand level must be an integer between 1 and 5.';
            }

            $rawSupply = $extract('supply_level');
            $supply = filter_var($rawSupply, FILTER_VALIDATE_INT);
            if ($supply === false || $supply < 1 || $supply > 5) {
                $errors[] = 'Supply level must be an integer between 1 and 5.';
            }

            $rawDate = $extract('data_date');
            $parsedDate = null;
            if ($rawDate === null || $rawDate === '') {
                $errors[] = 'Data date is required.';
            } else {
                try {
                    $parsedDate = Carbon::parse($rawDate)->format('Y-m-d');
                } catch (Throwable) {
                    $errors[] = "Invalid date '{$rawDate}'.";
                }
            }

            $sourceUrl = $extract('source_url');
            if ($sourceUrl !== null && $sourceUrl !== '' && !filter_var($sourceUrl, FILTER_VALIDATE_URL)) {
                $errors[] = 'Source URL must be a valid URL.';
            }

            $rowStatus = 'valid';
            $statusReason = 'Ready to import';

            if (!empty($errors)) {
                $rowStatus = 'invalid';
                $statusReason = implode(' ', $errors);
            } else {
                $dupKey = $product->id . '|' . $location->id . '|' . $parsedDate . '|' . number_format($price, 2, '.', '');
                if (isset($existingKeys[$dupKey]) || isset($seenInFile[$dupKey])) {
                    $rowStatus = 'duplicate';
                    $statusReason = isset($seenInFile[$dupKey])
                        ? 'Duplicate row within uploaded file.'
                        : 'Duplicate of existing database record.';
                } else {
                    $seenInFile[$dupKey] = true;
                }
            }

            $normalized = [
                'row_number' => $rowNumber,
                'status' => $rowStatus,
                'reason' => $statusReason,
                'title' => Str::limit((string) ($extract('title') ?: ($product?->name ?? '')), 255, ''),
                'description' => $extract('description'),
                'product_id' => $product?->id,
                'product_name' => $product?->name ?? ($rawProduct ?: '-'),
                'category_id' => $category?->id,
                'category_name' => $category?->name ?? ($rawCategory ?: '-'),
                'location_id' => $location?->id,
                'location_name' => $location?->name ?? ($rawLocation ?: '-'),
                'price' => $price,
                'min_price' => $minPrice,
                'max_price' => $maxPrice,
                'demand_level' => is_int($demand) ? $demand : null,
                'supply_level' => is_int($supply) ? $supply : null,
                'data_date' => $parsedDate,
                'source' => $extract('source') ?: null,
                'source_url' => $sourceUrl ?: null,
                'notes' => $extract('notes') ?: null,
                'tags' => $extract('tags') ?: '',
            ];

            if ($rowStatus === 'valid') {
                $validRows[] = $normalized;
            } elseif ($rowStatus === 'duplicate') {
                $duplicateRows[] = $normalized;
            } else {
                $invalidRows[] = $normalized;
            }

            $previewRows[] = $normalized;
        }

        return [
            'missing_mappings' => [],
            'valid_rows' => $validRows,
            'duplicate_rows' => $duplicateRows,
            'invalid_rows' => $invalidRows,
            'preview_rows' => $previewRows,
        ];
    }

    /**
     * Persist validated rows atomically inside a transaction.
     *
     * @param  array<int, array<string, mixed>>  $validRows
     * @param  array<int, string>  $defaultTagNames
     */
    public function commitImport(
        ImportBatch $batch,
        array $validRows,
        int $duplicateCount,
        int $invalidCount,
        User $actor,
        string $targetStatus,
        array $defaultTagNames = []
    ): ImportBatch {
        $isAdmin = $actor->isAdmin();
        $finalStatus = $isAdmin
            ? ($targetStatus === 'draft' ? 'draft' : 'approved')
            : ($targetStatus === 'draft' ? 'draft' : 'pending');

        $approvedBy = $finalStatus === 'approved' ? $actor->id : null;
        $approvedAt = $finalStatus === 'approved' ? now() : null;

        DB::transaction(function () use ($batch, $validRows, $duplicateCount, $invalidCount, $actor, $finalStatus, $approvedBy, $approvedAt, $defaultTagNames) {
            $tagCache = [];
            $resolveTagIds = function (array $names) use (&$tagCache): array {
                $ids = [];
                foreach ($names as $rawName) {
                    $clean = trim($rawName);
                    if ($clean === '') {
                        continue;
                    }
                    $slug = Str::slug($clean);
                    if ($slug === '') {
                        continue;
                    }
                    if (!isset($tagCache[$slug])) {
                        $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => Str::limit($clean, 50, '')]);
                        $tagCache[$slug] = $tag->id;
                    }
                    $ids[] = $tagCache[$slug];
                }

                return array_values(array_unique($ids));
            };

            $defaultTagIds = $resolveTagIds($defaultTagNames);

            foreach (array_chunk($validRows, 100) as $chunk) {
                foreach ($chunk as $row) {
                    $dataset = MarketData::create([
                        'user_id' => $actor->id,
                        'import_batch_id' => $batch->id,
                        'title' => $row['title'] ?: null,
                        'description' => $row['description'] ?: null,
                        'product_id' => $row['product_id'],
                        'category_id' => $row['category_id'],
                        'location_id' => $row['location_id'],
                        'price' => $row['price'],
                        'min_price' => $row['min_price'],
                        'max_price' => $row['max_price'],
                        'demand_level' => $row['demand_level'],
                        'supply_level' => $row['supply_level'],
                        'notes' => $row['notes'],
                        'source' => $row['source'],
                        'source_url' => $row['source_url'],
                        'data_date' => $row['data_date'],
                        'status' => $finalStatus,
                        'provenance_type' => 'manual',
                        'approved_by' => $approvedBy,
                        'approved_at' => $approvedAt,
                    ]);

                    $rowTagNames = $row['tags'] ? explode(',', $row['tags']) : [];
                    $tagIds = array_values(array_unique(array_merge($defaultTagIds, $resolveTagIds($rowTagNames))));
                    if (!empty($tagIds)) {
                        $dataset->tags()->syncWithoutDetaching($tagIds);
                    }
                }
            }

            $batch->update([
                'imported_rows' => count($validRows),
                'skipped_duplicates' => $duplicateCount,
                'failed_rows' => $invalidCount,
                'status' => 'completed',
                'summary' => [
                    'target_status' => $finalStatus,
                    'imported_count' => count($validRows),
                    'skipped_duplicates' => $duplicateCount,
                    'failed_rows' => $invalidCount,
                ],
            ]);

            AuditLogger::log(
                'dataset.bulk_imported',
                "Bulk imported {$batch->imported_rows} dataset entries from '{$batch->original_filename}' ({$duplicateCount} duplicates skipped, {$invalidCount} failed).",
                'ImportBatch',
                $batch->id,
                [
                    'filename' => $batch->original_filename,
                    'imported_rows' => count($validRows),
                    'skipped_duplicates' => $duplicateCount,
                    'failed_rows' => $invalidCount,
                    'status' => $finalStatus,
                ],
                $actor
            );
        });

        return $batch->fresh();
    }

    /**
     * Stream formula-safe CSV export.
     *
     * @param  iterable<int, MarketData>  $rows
     */
    public function streamCsvExport(iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Dataset ID', 'Title', 'Product', 'Category', 'Location', 'Region',
                'Price', 'Min Price', 'Max Price', 'Demand Level', 'Supply Level',
                'Status', 'Data Date', 'Source', 'Source URL', 'Tags', 'Contributor', 'Notes',
            ]);

            foreach ($rows as $row) {
                $tagList = $row->relationLoaded('tags') ? $row->tags->pluck('name')->implode(', ') : '';
                fputcsv($handle, array_map([self::class, 'sanitizeCell'], [
                    $row->id,
                    $row->display_title,
                    $row->product?->name ?? '-',
                    $row->category?->name ?? '-',
                    $row->location?->name ?? '-',
                    $row->location?->state ?? '-',
                    (float) $row->price,
                    $row->min_price !== null ? (float) $row->min_price : '',
                    $row->max_price !== null ? (float) $row->max_price : '',
                    $row->demand_level,
                    $row->supply_level,
                    $row->status,
                    optional($row->data_date)->format('Y-m-d'),
                    $row->source ?? '',
                    $row->source_url ?? '',
                    $tagList,
                    $row->user?->name ?? '-',
                    $row->notes ?? '',
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Stream formula-safe XLSX export via OpenSpout.
     *
     * @param  iterable<int, MarketData>  $rows
     */
    public function streamXlsxExport(iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'md_xlsx_');
            $writer = new XlsxWriter();
            $writer->openToFile($tmpFile);

            $writer->addRow(Row::fromValues([
                'Dataset ID', 'Title', 'Product', 'Category', 'Location', 'Region',
                'Price', 'Min Price', 'Max Price', 'Demand Level', 'Supply Level',
                'Status', 'Data Date', 'Source', 'Source URL', 'Tags', 'Contributor', 'Notes',
            ]));

            foreach ($rows as $row) {
                $tagList = $row->relationLoaded('tags') ? $row->tags->pluck('name')->implode(', ') : '';
                $writer->addRow(Row::fromValues(array_map([self::class, 'sanitizeCell'], [
                    $row->id,
                    $row->display_title,
                    $row->product?->name ?? '-',
                    $row->category?->name ?? '-',
                    $row->location?->name ?? '-',
                    $row->location?->state ?? '-',
                    (float) $row->price,
                    $row->min_price !== null ? (float) $row->min_price : '',
                    $row->max_price !== null ? (float) $row->max_price : '',
                    (int) $row->demand_level,
                    (int) $row->supply_level,
                    $row->status,
                    optional($row->data_date)->format('Y-m-d'),
                    $row->source ?? '',
                    $row->source_url ?? '',
                    $tagList,
                    $row->user?->name ?? '-',
                    $row->notes ?? '',
                ])));
            }

            $writer->close();
            readfile($tmpFile);
            @unlink($tmpFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
