<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Models\MarketData;
use App\Services\MarketDataSpreadsheetService;
use App\Services\SupabasePrivateStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MarketDataImportController extends Controller
{
    private const ALLOWED_MIMES = [
        'text/csv',
        'text/plain',
        'application/csv',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function __construct(private readonly MarketDataSpreadsheetService $spreadsheet)
    {
    }

    public function create(Request $request)
    {
        $this->authorize('create', MarketData::class);

        $recentBatches = ImportBatch::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->take(8)
            ->get();

        return view('market-data.import', compact('recentBatches'));
    }

    public function downloadTemplate(): StreamedResponse
    {
        $this->authorize('create', MarketData::class);

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'title', 'description', 'product', 'category', 'location',
                'price', 'min_price', 'max_price', 'demand_level', 'supply_level',
                'data_date', 'source', 'source_url', 'notes', 'tags',
            ]);
            fputcsv($handle, [
                'Q2 Mumbai GDP Benchmark',
                'Quarterly macroeconomic benchmark entry',
                'GDP Growth Rate',
                'Economy',
                'Mumbai',
                '7.25',
                '6.90',
                '7.50',
                '4',
                '3',
                now()->format('Y-m-d'),
                'Official Bureau',
                'https://example.org/data',
                'Sample template row',
                'macro,india,q2',
            ]);
            fclose($handle);
        }, 'market-data-import-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function preview(Request $request)
    {
        $this->authorize('create', MarketData::class);

        $allowedStatuses = $request->user()->isAdmin() ? 'nullable|in:draft,pending,approved' : 'nullable|in:draft,pending';
        $request->validate([
            'file' => 'required|file|max:' . MarketDataSpreadsheetService::MAX_FILE_SIZE_KB,
            'target_status' => $allowedStatuses,
            'default_tags' => 'nullable|string|max:255',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === 'xls') {
            return back()->withErrors([
                'file' => 'Legacy binary .xls files are not supported for security reasons. Please upload a .csv or .xlsx file.',
            ])->withInput();
        }

        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            return back()->withErrors([
                'file' => 'Only .csv and .xlsx spreadsheet files are allowed.',
            ])->withInput();
        }

        $mime = $file->getMimeType();
        if ($mime && !in_array($mime, self::ALLOWED_MIMES, true)) {
            return back()->withErrors([
                'file' => 'Invalid file MIME type detected.',
            ])->withInput();
        }

        $user = $request->user();
        $filename = $user->id . '_' . now()->timestamp . '_' . Str::uuid() . '.' . $extension;
        $storedPath = config('hosted_demo.enabled')
            ? app(SupabasePrivateStorage::class)->store('imports/' . $filename, $file)
            : $file->storeAs('imports', $filename, 'local');

        if (!$storedPath) {
            return back()->withErrors(['file' => 'Failed to store uploaded file securely.'])->withInput();
        }

        $fullPath = $this->localImportPath($storedPath);

        try {
            $parsed = $this->spreadsheet->parseFile($fullPath, $extension);
        } catch (Throwable $e) {
            $this->deleteImportPath($storedPath);
            $this->cleanupImportTemp($storedPath, $fullPath);

            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        $columnMap = $this->spreadsheet->suggestColumnMapping($parsed['headers']);
        $evaluation = $this->spreadsheet->evaluateRows($parsed['headers'], $parsed['rows'], $columnMap);

        $batch = ImportBatch::create([
            'user_id' => $user->id,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $storedPath,
            'file_type' => $extension,
            'total_rows' => count($parsed['rows']),
            'status' => 'preview',
            'summary' => [
                'target_status' => $request->input('target_status', 'pending'),
                'default_tags' => $request->input('default_tags', ''),
            ],
        ]);
        $this->cleanupImportTemp($storedPath, $fullPath);

        return view('market-data.import-preview', [
            'batch' => $batch,
            'headers' => $parsed['headers'],
            'columnMap' => $columnMap,
            'targetFields' => MarketDataSpreadsheetService::TARGET_FIELDS,
            'evaluation' => $evaluation,
            'targetStatus' => $request->input('target_status', 'pending'),
            'defaultTags' => $request->input('default_tags', ''),
        ]);
    }

    public function remapPreview(Request $request, ImportBatch $batch)
    {
        $this->authorizeBatchOwner($batch, $request);

        $allowedStatuses = $request->user()->isAdmin() ? 'nullable|in:draft,pending,approved' : 'nullable|in:draft,pending';
        $validatedMeta = $request->validate([
            'target_status' => $allowedStatuses,
            'default_tags' => 'nullable|string|max:255',
        ]);

        $columnMap = $request->input('mapping', []);
        $targetStatus = $validatedMeta['target_status'] ?? 'pending';
        $defaultTags = (string) ($validatedMeta['default_tags'] ?? '');

        try {
            $fullPath = $this->localImportPath($batch->file_path);
        } catch (Throwable) {
            return redirect()->route('market-data.import')->withErrors(['file' => 'Import file expired or missing. Please upload again.']);
        }

        try {
            $parsed = $this->spreadsheet->parseFile($fullPath, $batch->file_type);
        } finally {
            $this->cleanupImportTemp($batch->file_path, $fullPath);
        }
        $evaluation = $this->spreadsheet->evaluateRows($parsed['headers'], $parsed['rows'], $columnMap);

        return view('market-data.import-preview', [
            'batch' => $batch,
            'headers' => $parsed['headers'],
            'columnMap' => $columnMap,
            'targetFields' => MarketDataSpreadsheetService::TARGET_FIELDS,
            'evaluation' => $evaluation,
            'targetStatus' => $targetStatus,
            'defaultTags' => $defaultTags,
        ]);
    }

    public function confirm(Request $request, ImportBatch $batch)
    {
        $this->authorizeBatchOwner($batch, $request);

        if ($batch->status === 'completed') {
            return redirect()->route('market-data.mine')->with('info', 'This import batch has already been committed.');
        }

        $allowedStatuses = $request->user()->isAdmin() ? 'nullable|in:draft,pending,approved' : 'nullable|in:draft,pending';
        $validatedMeta = $request->validate([
            'target_status' => $allowedStatuses,
            'default_tags' => 'nullable|string|max:255',
        ]);

        $columnMap = $request->input('mapping', []);
        $targetStatus = $validatedMeta['target_status'] ?? 'pending';
        $defaultTagsRaw = (string) ($validatedMeta['default_tags'] ?? '');
        $defaultTags = array_filter(array_map('trim', explode(',', $defaultTagsRaw)));

        try {
            $fullPath = $this->localImportPath($batch->file_path);
        } catch (Throwable) {
            return redirect()->route('market-data.import')->withErrors(['file' => 'Import file missing. Please upload again.']);
        }
        try {
            $parsed = $this->spreadsheet->parseFile($fullPath, $batch->file_type);
        } finally {
            $this->cleanupImportTemp($batch->file_path, $fullPath);
        }
        $evaluation = $this->spreadsheet->evaluateRows($parsed['headers'], $parsed['rows'], $columnMap);

        if (!empty($evaluation['missing_mappings'])) {
            return back()->withErrors([
                'mapping' => 'Please map all required columns: ' . implode(', ', $evaluation['missing_mappings']),
            ]);
        }

        if (empty($evaluation['valid_rows'])) {
            return back()->withErrors([
                'import' => 'No valid non-duplicate rows are available to import. Fix the spreadsheet errors or duplicates and try again.',
            ]);
        }

        $committed = $this->spreadsheet->commitImport(
            $batch,
            $evaluation['valid_rows'],
            count($evaluation['duplicate_rows']),
            count($evaluation['invalid_rows']),
            $request->user(),
            $targetStatus,
            $defaultTags
        );

        $redirectRoute = $request->user()->isAdmin() ? 'market-data.index' : 'market-data.mine';

        return redirect()
            ->route($redirectRoute)
            ->with(
                'success',
                "Import completed: {$committed->imported_rows} rows imported, {$committed->skipped_duplicates} duplicates skipped, {$committed->failed_rows} invalid rows skipped."
            );
    }

    private function authorizeBatchOwner(ImportBatch $batch, Request $request): void
    {
        if ($batch->user_id !== $request->user()->id && !$request->user()->isAdmin()) {
            abort(403);
        }
    }

    private function localImportPath(string $storedPath): string
    {
        if (str_starts_with($storedPath, 'supabase://')) {
            return app(SupabasePrivateStorage::class)->localTempCopy(substr($storedPath, strlen('supabase://')));
        }

        if (!Storage::disk('local')->exists($storedPath)) {
            throw new \RuntimeException('Import file is missing.');
        }

        return Storage::disk('local')->path($storedPath);
    }

    private function cleanupImportTemp(string $storedPath, string $fullPath): void
    {
        if (str_starts_with($storedPath, 'supabase://') && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function deleteImportPath(string $storedPath): void
    {
        if (str_starts_with($storedPath, 'supabase://')) {
            app(SupabasePrivateStorage::class)->delete(substr($storedPath, strlen('supabase://')));
            return;
        }

        Storage::disk('local')->delete($storedPath);
    }
}
