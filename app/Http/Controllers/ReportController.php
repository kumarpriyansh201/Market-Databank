<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Report;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use App\Services\MarketDataSpreadsheetService;
use App\Services\SupabasePrivateStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    protected const ALLOWED_MIMES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'text/csv',
        'text/plain',
        'application/csv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'image/jpeg',
        'image/png',
    ];

    protected const ALLOWED_EXTENSIONS = ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'jpg', 'jpeg', 'png'];
    protected const MAX_FILE_SIZE = 20 * 1024 * 1024;

    public function index(Request $request)
    {
        $query = Report::with('user');
        $user = $request->user();

        if ($user->isAdmin()) {
            // Admins see all uploaded/created reports for moderation and management.
        } elseif ($user->isContributor()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('status', 'approved');
            });
        } else {
            $query->where('status', 'approved');
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $reports = $query->latest()->paginate(15)->withQueryString();

        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $regions = Location::query()->select('state')->whereNotNull('state')->distinct()->orderBy('state')->pluck('state');
        $yearExpr = match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y', data_date)",
            'pgsql' => 'EXTRACT(YEAR FROM data_date)',
            default => 'YEAR(data_date)',
        };
        $years = MarketData::query()
            ->whereNotNull('data_date')
            ->selectRaw("DISTINCT {$yearExpr} as year")
            ->orderByDesc('year')
            ->pluck('year')
            ->filter()
            ->values();

        return view('reports.index', compact('reports', 'categories', 'regions', 'years'));
    }

    public function create()
    {
        $this->authorize('create', Report::class);

        return view('reports.create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', Report::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'type' => 'required|in:market_analysis,price_trend,demand_supply,custom',
            'file' => 'nullable|file|mimes:pdf,csv,xlsx|max:10240',
        ]);

        if (config('hosted_demo.enabled') && $request->hasFile('file') && !config('hosted_demo.uploads_enabled', false)) {
            return response()->view('errors.hosted-demo-feature', ['feature' => 'Persistent file uploads'], 503);
        }

        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $data = [
            'user_id' => $user->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'type' => $validated['type'],
            'status' => $isAdmin ? 'approved' : 'pending',
            'approved_by' => $isAdmin ? $user->id : null,
            'approved_at' => $isAdmin ? now() : null,
        ];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            if (!in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
                return back()->withErrors(['file' => 'File type not allowed.'])->withInput();
            }

            $filename = $user->id . '_' . now()->timestamp . '_' . Str::uuid() . '.' . $file->getClientOriginalExtension();
            $path = $this->storeReportFile($file, 'reports/' . $filename);

            if (!$path) {
                return back()->withErrors(['file' => 'Failed to upload file.'])->withInput();
            }

            $data['file_path'] = $path;
            $data['original_filename'] = $file->getClientOriginalName();
            $data['file_type'] = $file->getMimeType();
            $data['file_size'] = $file->getSize();
        }

        Report::create($data);

        $message = $isAdmin
            ? 'Report created successfully!'
            : 'Report submitted successfully! It will be visible after admin approval.';

        return redirect()->route('reports.index')->with('success', $message);
    }

    /**
     * Show upload form for file uploads.
     */
    public function createUpload()
    {
        $this->authorize('create', Report::class);

        return view('reports.upload');
    }

    /**
     * Store uploaded report file on protected private local storage.
     */
    public function storeUpload(Request $request)
    {
        $this->authorize('create', Report::class);

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'file' => 'required|file|mimes:' . implode(',', self::ALLOWED_EXTENSIONS) . '|max:' . (self::MAX_FILE_SIZE / 1024),
        ]);

        if (!$request->hasFile('file')) {
            return back()->withErrors(['file' => 'File is required.']);
        }

        if (config('hosted_demo.enabled') && !config('hosted_demo.uploads_enabled', false)) {
            return response()->view('errors.hosted-demo-feature', ['feature' => 'Persistent private file uploads'], 503);
        }

        $file = $request->file('file');

        if (!in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
            return back()->withErrors(['file' => 'File type not allowed.'])->withInput();
        }

        $user = $request->user();
        $extension = strtolower($file->getClientOriginalExtension());
        $filename = $user->id . '_' . now()->timestamp . '_' . Str::uuid() . '.' . $extension;

        $path = $this->storeReportFile($file, 'reports/' . $filename);

        if (!$path) {
            return back()->withErrors(['file' => 'Failed to upload file.'])->withInput();
        }

        $isAdmin = $user->isAdmin();

        Report::create([
            'user_id' => $user->id,
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'file_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'title' => $request->title,
            'description' => $request->description,
            'type' => 'custom',
            'status' => $isAdmin ? 'approved' : 'pending',
            'approved_by' => $isAdmin ? $user->id : null,
            'approved_at' => $isAdmin ? now() : null,
        ]);

        $message = $isAdmin
            ? 'Report uploaded successfully!'
            : 'Report uploaded successfully! Awaiting admin approval.';

        return redirect()->route('reports.myUploads')->with('success', $message);
    }

    /**
     * List contributor's uploaded reports.
     */
    public function myUploads()
    {
        $this->authorize('create', Report::class);

        $reports = Auth::user()->reports()
            ->whereNotNull('file_size')
            ->latest()
            ->paginate(15);

        return view('reports.my-uploads', compact('reports'));
    }

    /**
     * Show pending reports for admin approval.
     */
    public function pending()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $pendingReports = Report::where('status', 'pending')
            ->with('user')
            ->latest()
            ->paginate(15);

        return view('reports.pending', compact('pendingReports'));
    }

    /**
     * Approve a report (admin only).
     */
    public function approve(Report $report)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $report->update([
            'status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        AuditLogger::log(
            'report.approved',
            "Report '{$report->title}' (#{$report->id}) was approved.",
            'Report',
            $report->id,
            ['title' => $report->title, 'owner_id' => $report->user_id]
        );

        $submitterName = $report->user?->name ?? 'Contributor';

        if ($report->user_id) {
            UserNotification::create([
                'user_id' => $report->user_id,
                'title' => 'Report Approved',
                'message' => "Your report '{$report->title}' has been approved.",
                'type' => 'success',
                'link' => route('reports.index'),
            ]);
        }

        $now = now();
        $viewerIds = User::where('role', 'viewer')->where('is_active', true)->pluck('id');
        if ($viewerIds->isNotEmpty()) {
            $notifications = $viewerIds->map(fn ($viewerId) => [
                'user_id' => $viewerId,
                'title' => 'New Report Available',
                'message' => "New report '{$report->title}' has been uploaded by {$submitterName}.",
                'type' => 'info',
                'link' => route('reports.index'),
                'is_read' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            UserNotification::insert($notifications);
        }

        return back()->with('success', 'Report approved successfully.');
    }

    /**
     * Reject a report (admin only).
     */
    public function reject(Request $request, Report $report)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $this->deleteReportFile($report->file_path);

        $report->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
        ]);

        AuditLogger::log(
            'report.rejected',
            "Report '{$report->title}' (#{$report->id}) was rejected.",
            'Report',
            $report->id,
            ['reason' => $request->rejection_reason, 'owner_id' => $report->user_id]
        );

        if ($report->user_id) {
            UserNotification::create([
                'user_id' => $report->user_id,
                'title' => 'Report Rejected',
                'message' => "Your report '{$report->title}' was rejected: {$request->rejection_reason}",
                'type' => 'error',
                'link' => route('reports.index'),
            ]);
        }

        return back()->with('success', 'Report rejected successfully.');
    }

    /**
     * Download a report file from protected storage.
     */
    public function downloadUpload(Report $report)
    {
        $this->authorize('downloadUpload', $report);

        $resolved = $this->resolveReportStorage($report);

        return $this->downloadStoredFile($resolved, $report->original_filename ?: basename($resolved['path']));
    }

    /**
     * Delete a pending report upload (owner only).
     */
    public function destroyUpload(Report $report)
    {
        if ($report->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        if ($report->status !== 'pending') {
            return back()->withErrors(['error' => 'Can only delete pending reports.']);
        }

        $this->deleteReportFile($report->file_path);
        $report->delete();

        return redirect()->route('reports.myUploads')->with('success', 'Report deleted successfully.');
    }

    /**
     * View an authorized report file in browser or download non-previewable formats.
     */
    public function view(Report $report)
    {
        $this->authorize('view', $report);

        if (!$report->file_path) {
            return back()->with('error', 'No file attached to this report.');
        }

        $resolved = $this->resolveReportStorage($report);
        $disk = $resolved['disk'];
        $path = $resolved['path'];
        if ($disk === 'supabase') {
            $object = app(SupabasePrivateStorage::class)->retrieve($path);
            abort_unless($object, 404, 'File not found');
            $mimeType = $object['content_type'];

            if (in_array($mimeType, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                return response($object['body'], 200, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store',
                ]);
            }

            return $this->downloadStoredFile($resolved, $report->original_filename ?: basename($path));
        }

        $fullPath = Storage::disk($disk)->path($path);
        $mimeType = Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream';

        if (in_array($mimeType, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
            return response()->file($fullPath, [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $this->downloadStoredFile($resolved, $report->original_filename ?: basename($path));
    }

    public function download(Report $report)
    {
        $this->authorize('download', $report);

        if (!$report->file_path) {
            return back()->with('error', 'No file attached to this report.');
        }

        $resolved = $this->resolveReportStorage($report);
        $report->increment('download_count');

        return $this->downloadStoredFile(
            $resolved,
            $report->original_filename ?: basename($resolved['path'])
        );
    }

    public function destroy(Report $report)
    {
        $this->authorize('delete', $report);

        $this->deleteReportFile($report->file_path);
        $report->delete();

        return back()->with('success', 'Report deleted.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = $this->buildMarketDataExportQuery($request)->get();

        $filename = 'market-report-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Product', 'Category', 'Region', 'Price', 'Demand', 'Supply', 'Date', 'Source']);

            foreach ($rows as $row) {
                fputcsv($handle, array_map([MarketDataSpreadsheetService::class, 'sanitizeCell'], [
                    $row->product->name ?? '-',
                    $row->category->name ?? '-',
                    $row->location->state ?? '-',
                    $row->price,
                    $row->demand_level,
                    $row->supply_level,
                    optional($row->data_date)->format('Y-m-d'),
                    $row->source,
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $rows = $this->buildMarketDataExportQuery($request)->take(500)->get();

        $categoryName = null;
        if ($request->filled('category_id')) {
            $categoryName = Category::query()->whereKey($request->category_id)->value('name');
        }

        $pdf = Pdf::loadView('reports.export-pdf', [
            'rows' => $rows,
            'filters' => [
                'category' => $categoryName,
                'year' => $request->year,
                'region' => $request->region,
            ],
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('market-report-' . now()->format('Ymd-His') . '.pdf');
    }

    private function buildMarketDataExportQuery(Request $request)
    {
        $query = MarketData::approved()->with(['product', 'category', 'location']);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('year')) {
            $query->whereYear('data_date', $request->year);
        }

        if ($request->filled('region')) {
            $query->whereHas('location', function ($q) use ($request) {
                $q->where('state', $request->region);
            });
        }

        return $query->latest('data_date');
    }

    /**
     * Resolve the storage disk for a report file (local private first, public legacy fallback).
     */
    private function resolveReportStorage(Report $report): array
    {
        if (!$report->file_path) {
            abort(404, 'File not found');
        }

        if (str_starts_with($report->file_path, 'supabase://')) {
            return ['disk' => 'supabase', 'path' => substr($report->file_path, strlen('supabase://'))];
        }

        if (Storage::disk('local')->exists($report->file_path)) {
            return ['disk' => 'local', 'path' => $report->file_path];
        }

        if (Storage::disk('public')->exists($report->file_path)) {
            return ['disk' => 'public', 'path' => $report->file_path];
        }

        abort(404, 'File not found');
    }

    private function deleteReportFile(?string $filePath): void
    {
        if (!$filePath) {
            return;
        }

        if (str_starts_with($filePath, 'supabase://')) {
            app(SupabasePrivateStorage::class)->delete(substr($filePath, strlen('supabase://')));

            return;
        }

        if (Storage::disk('local')->exists($filePath)) {
            Storage::disk('local')->delete($filePath);
        }

        if (Storage::disk('public')->exists($filePath)) {
            Storage::disk('public')->delete($filePath);
        }
    }

    private function storeReportFile(\Illuminate\Http\UploadedFile $file, string $path): ?string
    {
        if (config('hosted_demo.enabled')) {
            if (!config('hosted_demo.uploads_enabled', false)) {
                return null;
            }

            return app(SupabasePrivateStorage::class)->store($path, $file);
        }

        return $file->storeAs(dirname($path), basename($path), 'local');
    }

    private function downloadStoredFile(array $resolved, string $filename)
    {
        if ($resolved['disk'] !== 'supabase') {
            return Storage::disk($resolved['disk'])->download($resolved['path'], $filename);
        }

        $object = app(SupabasePrivateStorage::class)->retrieve($resolved['path']);
        abort_unless($object, 404, 'File not found');

        return response($object['body'], 200, [
            'Content-Type' => $object['content_type'],
            'Content-Disposition' => 'attachment; filename="' . addcslashes(basename($filename), '"\\') . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
