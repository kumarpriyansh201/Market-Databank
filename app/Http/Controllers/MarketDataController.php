<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DatasetInteraction;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\Tag;
use App\Services\AuditLogger;
use App\Services\MarketDataSpreadsheetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketDataController extends Controller
{
    public function __construct(private readonly MarketDataSpreadsheetService $spreadsheet)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = MarketData::with(['product', 'category', 'location', 'user', 'tags'])
            ->withAvg('approvedReviews as avg_rating', 'rating')
            ->withCount([
                'approvedReviews as reviews_count',
                'interactions as downloads_count' => fn ($q) => $q->where('interaction_type', 'download'),
            ]);

        // Enforce status visibility boundaries
        if ($user->isAdmin() && $request->filled('status') && in_array($request->status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $request->status);
        } elseif ($user->isContributor() && $request->filled('status') && in_array($request->status, ['draft', 'pending', 'approved', 'rejected'], true)) {
            if ($request->status === 'approved') {
                $query->approved();
            } else {
                $query->where('user_id', $user->id)->where('status', $request->status);
            }
        } else {
            $query->approved();
        }

        $this->applyCatalogFilters($query, $request);

        switch ($request->get('sort', 'latest')) {
            case 'oldest':
                $query->orderBy('data_date')->orderBy('id');
                break;
            case 'price_asc':
                $query->orderBy('price');
                break;
            case 'price_desc':
                $query->orderByDesc('price');
                break;
            case 'rating_desc':
                $query->orderByDesc('avg_rating')->latest('data_date');
                break;
            case 'popular':
                $query->orderByDesc('downloads_count')->latest('data_date');
                break;
            default:
                $query->latest('data_date')->latest('id');
                break;
        }

        $marketData = $query->paginate(15)->withQueryString();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $locations = Location::orderBy('name')->get();
        $tags = Tag::orderBy('name')->get();
        $regions = Location::query()->select('state')->whereNotNull('state')->distinct()->orderBy('state')->pluck('state');
        $sources = MarketData::approved()->whereNotNull('source')->where('source', '!=', '')->distinct()->orderBy('source')->pluck('source');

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

        $savedIds = $user->isUser()
            ? $user->savedDatasets()->pluck('market_data.id')->flip()->all()
            : [];

        return view('market-data.index', compact(
            'marketData',
            'categories',
            'products',
            'locations',
            'tags',
            'regions',
            'sources',
            'years',
            'savedIds'
        ));
    }

    public function mine(Request $request)
    {
        $query = MarketData::with(['product', 'category', 'location', 'tags'])
            ->where('user_id', $request->user()->id);

        if ($request->filled('status') && in_array($request->status, ['draft', 'pending', 'approved', 'rejected'], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
            });
        }

        $datasets = $query->latest('data_date')->latest('id')->paginate(15)->withQueryString();

        return view('market-data.mine', compact('datasets'));
    }

    public function saved(Request $request)
    {
        $savedDatasets = $request->user()->savedDatasets()
            ->with(['product', 'category', 'location', 'user', 'tags'])
            ->approved()
            ->latest('market_data.data_date')
            ->paginate(15);

        return view('market-data.saved', compact('savedDatasets'));
    }

    public function show(Request $request, MarketData $marketData)
    {
        $this->authorize('view', $marketData);

        $user = $request->user();
        $marketData->load(['product', 'category', 'location', 'user', 'comments.user', 'approvedBy', 'tags', 'importBatch']);

        DatasetInteraction::create([
            'market_data_id' => $marketData->id,
            'user_id' => $user->id,
            'interaction_type' => 'view',
        ]);

        $relatedData = MarketData::approved()
            ->with(['location', 'product'])
            ->where('product_id', $marketData->product_id)
            ->where('id', '!=', $marketData->id)
            ->latest('data_date')
            ->take(5)
            ->get();

        // Paginated dataset preview: if part of an import batch, preview that batch; otherwise product series
        $previewQuery = MarketData::with(['product', 'category', 'location']);
        if ($marketData->import_batch_id) {
            $previewQuery->where('import_batch_id', $marketData->import_batch_id);
        } else {
            $previewQuery->where('product_id', $marketData->product_id);
        }
        if ($marketData->status === 'approved') {
            $previewQuery->approved();
        } else {
            $previewQuery->where(function ($q) use ($marketData) {
                $q->approved()->orWhere('id', $marketData->id);
            });
        }
        $previewRows = $previewQuery->latest('data_date')->paginate(10, ['*'], 'preview_page')->withQueryString();

        $priceHistory = MarketData::approved()
            ->where('product_id', $marketData->product_id)
            ->where('location_id', $marketData->location_id)
            ->orderBy('data_date')
            ->select('data_date', 'price', 'min_price', 'max_price')
            ->take(30)
            ->get();

        $reviewsQuery = $marketData->reviews()->with('user')->latest();
        if (!$user->isAdmin()) {
            $reviewsQuery->where(function ($q) use ($user) {
                $q->where('is_approved', true)->orWhere('user_id', $user->id);
            });
        }
        $reviews = $reviewsQuery->get();
        $userReview = $reviews->firstWhere('user_id', $user->id);
        $approvedReviews = $reviews->where('is_approved', true);
        $averageRating = $approvedReviews->count() > 0 ? round((float) $approvedReviews->avg('rating'), 1) : null;

        $totalViews = $marketData->interactions()->where('interaction_type', 'view')->count();
        $totalDownloads = $marketData->interactions()->where('interaction_type', 'download')->count();
        $recentDownloads = $marketData->interactions()
            ->with('user')
            ->where('interaction_type', 'download')
            ->latest()
            ->take(5)
            ->get();

        $isSaved = $user->isUser()
            ? $user->savedDatasets()->where('market_data_id', $marketData->id)->exists()
            : false;

        return view('market-data.show', compact(
            'marketData',
            'relatedData',
            'previewRows',
            'priceHistory',
            'reviews',
            'userReview',
            'approvedReviews',
            'averageRating',
            'totalViews',
            'totalDownloads',
            'recentDownloads',
            'isSaved'
        ));
    }

    public function download(Request $request, MarketData $marketData): StreamedResponse
    {
        $this->authorize('view', $marketData);

        $marketData->load(['product', 'category', 'location', 'user', 'tags']);

        DatasetInteraction::create([
            'market_data_id' => $marketData->id,
            'user_id' => $request->user()->id,
            'interaction_type' => 'download',
        ]);

        // Export batch rows if dataset belongs to an import batch; restrict non-approved exports strictly to owner rows matching non-draft status or the viewed record
        $rows = $marketData->import_batch_id
            ? MarketData::with(['product', 'category', 'location', 'user', 'tags'])
                ->where('import_batch_id', $marketData->import_batch_id)
                ->when(
                    $marketData->status === 'approved',
                    fn ($q) => $q->approved(),
                    fn ($q) => $q->where('user_id', $marketData->user_id)
                        ->where(function ($sub) use ($marketData) {
                            $sub->where('status', $marketData->status)->orWhere('id', $marketData->id);
                        })
                )
                ->orderBy('data_date')
                ->get()
            : collect([$marketData]);

        $format = strtolower((string) $request->query('format', 'csv'));
        if ($format === 'xlsx') {
            $filename = 'dataset-' . $marketData->id . '-' . now()->format('Ymd-His') . '.xlsx';

            return $this->spreadsheet->streamXlsxExport($rows, $filename);
        }

        $filename = 'dataset-' . $marketData->id . '-' . now()->format('Ymd-His') . '.csv';

        return $this->spreadsheet->streamCsvExport($rows, $filename);
    }

    public function export(Request $request, string $format = 'csv'): StreamedResponse
    {
        $query = MarketData::with(['product', 'category', 'location', 'user', 'tags'])->approved();
        $this->applyCatalogFilters($query, $request);
        $rows = $query->latest('data_date')->take(2000)->get();

        $timestamp = now()->format('Ymd-His');
        if (strtolower($format) === 'xlsx') {
            return $this->spreadsheet->streamXlsxExport($rows, "market-data-export-{$timestamp}.xlsx");
        }

        return $this->spreadsheet->streamCsvExport($rows, "market-data-export-{$timestamp}.csv");
    }

    public function toggleSave(Request $request, MarketData $marketData)
    {
        if ($marketData->status !== 'approved') {
            return back()->with('error', 'Only approved datasets can be saved.');
        }

        $user = $request->user();

        if ($user->savedDatasets()->where('market_data_id', $marketData->id)->exists()) {
            $user->savedDatasets()->detach($marketData->id);

            return back()->with('success', 'Dataset removed from saved list.');
        }

        $user->savedDatasets()->attach($marketData->id);

        return back()->with('success', 'Dataset saved successfully.');
    }

    public function create()
    {
        $this->authorize('create', MarketData::class);

        $products = Product::where('is_active', true)->orderBy('name')->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $locations = Location::orderBy('name')->get();
        $existingTags = Tag::orderBy('name')->pluck('name');

        return view('market-data.create', compact('products', 'categories', 'locations', 'existingTags'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', MarketData::class);

        $validated = $this->validateMarketData($request);
        $user = $request->user();
        $isDraft = $request->input('action') === 'draft';

        $validated['user_id'] = $user->id;
        $validated['provenance_type'] = 'manual';

        if ($isDraft) {
            $validated['status'] = 'draft';
            $validated['approved_by'] = null;
            $validated['approved_at'] = null;
            $validated['rejection_reason'] = null;
        } elseif ($user->isAdmin()) {
            $validated['status'] = 'approved';
            $validated['approved_by'] = $user->id;
            $validated['approved_at'] = now();
            $validated['rejection_reason'] = null;
        } else {
            $validated['status'] = 'pending';
            $validated['approved_by'] = null;
            $validated['approved_at'] = null;
            $validated['rejection_reason'] = null;
        }

        $tagInput = $validated['tags'] ?? '';
        unset($validated['tags']);

        $dataset = MarketData::create($validated);
        $this->syncTags($dataset, $tagInput);

        AuditLogger::log(
            $isDraft ? 'dataset.draft_saved' : 'dataset.submitted',
            "Dataset '{$dataset->display_title}' created with status '{$dataset->status}'.",
            'MarketData',
            $dataset->id,
            ['status' => $dataset->status, 'product_id' => $dataset->product_id],
            $user,
            $request
        );

        $message = match ($dataset->status) {
            'draft' => 'Dataset saved as draft.',
            'approved' => 'Market data published successfully!',
            default => 'Market data submitted successfully! It will be visible after admin approval.',
        };

        $redirectRoute = $user->isContributor() && $dataset->status === 'draft'
            ? 'market-data.mine'
            : 'market-data.index';

        return redirect()->route($redirectRoute)->with('success', $message);
    }

    public function edit(MarketData $marketData)
    {
        $this->authorize('update', $marketData);

        $marketData->load('tags');
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $locations = Location::orderBy('name')->get();
        $tagString = $marketData->tags->pluck('name')->implode(', ');

        return view('market-data.edit', compact('marketData', 'products', 'categories', 'locations', 'tagString'));
    }

    public function update(Request $request, MarketData $marketData)
    {
        $this->authorize('update', $marketData);

        $validated = $this->validateMarketData($request);
        $user = $request->user();
        $isDraft = $request->input('action') === 'draft';

        if ($isDraft && !$user->isAdmin()) {
            $validated['status'] = 'draft';
            $validated['approved_by'] = null;
            $validated['approved_at'] = null;
            $validated['rejection_reason'] = null;
        } elseif (!$user->isAdmin()) {
            $validated['status'] = 'pending';
            $validated['approved_by'] = null;
            $validated['approved_at'] = null;
            $validated['rejection_reason'] = null;
        }

        $tagInput = $validated['tags'] ?? '';
        unset($validated['tags']);

        $marketData->update($validated);
        $this->syncTags($marketData, $tagInput);

        AuditLogger::log(
            'dataset.updated',
            "Dataset '{$marketData->display_title}' updated (status: {$marketData->status}).",
            'MarketData',
            $marketData->id,
            ['status' => $marketData->status],
            $user,
            $request
        );

        return redirect()->route('market-data.index')
            ->with('success', 'Market data updated successfully!');
    }

    public function submit(Request $request, MarketData $marketData)
    {
        $this->authorize('update', $marketData);

        if ($marketData->status !== 'draft' && $marketData->status !== 'rejected') {
            return back()->with('info', 'Only draft or rejected datasets can be submitted for review.');
        }

        $marketData->update([
            'status' => 'pending',
            'rejection_reason' => null,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        AuditLogger::log(
            'dataset.submitted',
            "Dataset '{$marketData->display_title}' submitted for admin approval.",
            'MarketData',
            $marketData->id,
            ['status' => 'pending'],
            $request->user(),
            $request
        );

        return back()->with('success', 'Dataset submitted for admin approval!');
    }

    public function destroy(Request $request, MarketData $marketData)
    {
        $this->authorize('delete', $marketData);

        $id = $marketData->id;
        $title = $marketData->display_title;
        $marketData->delete();

        AuditLogger::log(
            'dataset.deleted',
            "Dataset '{$title}' (#{$id}) was deleted.",
            'MarketData',
            $id,
            [],
            $request->user(),
            $request
        );

        return redirect()->route('market-data.index')
            ->with('success', 'Market data deleted successfully!');
    }

    private function applyCatalogFilters($query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('source', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }
        if ($request->filled('year')) {
            $query->whereYear('data_date', $request->year);
        }
        if ($request->filled('region')) {
            $query->whereHas('location', function ($q) use ($request) {
                $q->where('state', $request->region);
            });
        }
        if ($request->filled('location_id')) {
            $query->where('location_id', $request->location_id);
        }
        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }
        if ($request->filled('tag')) {
            $tagValue = $request->tag;
            $query->whereHas('tags', function ($q) use ($tagValue) {
                $q->where(function ($tagQuery) use ($tagValue) {
                    $tagQuery->where('slug', $tagValue);

                    if (ctype_digit((string) $tagValue)) {
                        $tagQuery->orWhere('tags.id', (int) $tagValue);
                    }
                });
            });
        }
        if ($request->filled('date_from')) {
            $query->where('data_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('data_date', '<=', $request->date_to);
        }
        if ($request->filled('provenance')) {
            if ($request->provenance === 'real') {
                $query->excludingDemonstration();
            } elseif (in_array($request->provenance, ['manual', 'external_generated', 'demonstration'], true)) {
                $query->where('provenance_type', $request->provenance);
            }
        }
    }

    private function validateMarketData(Request $request): array
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'product_id' => 'required|exists:products,id',
            'category_id' => 'required|exists:categories,id',
            'location_id' => 'required|exists:locations,id',
            'price' => 'required|numeric|min:0',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'demand_level' => 'required|integer|min:1|max:5',
            'supply_level' => 'required|integer|min:1|max:5',
            'notes' => 'nullable|string|max:1000',
            'source' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:500',
            'data_date' => 'required|date',
            'tags' => 'nullable|string|max:500',
        ]);

        $price = (float) $validated['price'];
        $minPrice = isset($validated['min_price']) ? (float) $validated['min_price'] : null;
        $maxPrice = isset($validated['max_price']) ? (float) $validated['max_price'] : null;

        if ($minPrice !== null && $minPrice > $price) {
            throw ValidationException::withMessages([
                'min_price' => 'Minimum price cannot be greater than the price.',
            ]);
        }

        if ($maxPrice !== null && $maxPrice < $price) {
            throw ValidationException::withMessages([
                'max_price' => 'Maximum price cannot be less than the price.',
            ]);
        }

        if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
            throw ValidationException::withMessages([
                'max_price' => 'Maximum price must be greater than or equal to minimum price.',
            ]);
        }

        return $validated;
    }

    private function syncTags(MarketData $dataset, ?string $tagString): void
    {
        if ($tagString === null) {
            return;
        }

        $tagIds = [];
        foreach (explode(',', $tagString) as $raw) {
            $name = trim($raw);
            if ($name === '') {
                continue;
            }
            $slug = Str::slug($name);
            if ($slug === '') {
                continue;
            }
            $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => Str::limit($name, 50, '')]);
            $tagIds[] = $tag->id;
        }

        $dataset->tags()->sync(array_values(array_unique($tagIds)));
    }
}
