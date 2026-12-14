@extends('layouts.app')
@section('title', 'Market Data - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1>Market Data</h1>
        <p>Browse, filter, preview, and export contributor, external-feed, and demonstration sample datasets.</p>
    </div>
    @if(auth()->user()->isContributor() || auth()->user()->isAdmin())
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('market-data.import') }}" class="btn btn-outline-modern">
                <i class="fas fa-file-excel me-1"></i> Bulk Import
            </a>
            <a href="{{ route('market-data.create') }}" class="btn btn-primary-modern">
                <i class="fas fa-upload me-1"></i> Upload Dataset
            </a>
        </div>
    @endif
</div>

<!-- Filters & Sorting -->
<div class="card-modern mb-4">
    <div class="card-body-modern">
        <form method="GET" action="{{ route('market-data.index') }}" class="form-modern">
            <div class="row g-2 align-items-end surface-subtle p-3 rounded-3 border">
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label small text-uppercase text-muted" for="mdSearch"><i class="fas fa-search me-1"></i>Search</label>
                    <input id="mdSearch" type="text" name="search" class="form-control form-control-sm" placeholder="Title, product, source..." value="{{ request('search') }}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdCategory">Category</label>
                    <select id="mdCategory" name="category_id" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdProduct">Product</label>
                    <select id="mdProduct" name="product_id" class="form-select form-select-sm">
                        <option value="">All Products</option>
                        @foreach($products as $prod)
                            <option value="{{ $prod->id }}" {{ request('product_id') == $prod->id ? 'selected' : '' }}>{{ $prod->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdRegion">Region</label>
                    <select id="mdRegion" name="region" class="form-select form-select-sm">
                        <option value="">All Regions</option>
                        @foreach($regions as $region)
                            <option value="{{ $region }}" {{ request('region') == $region ? 'selected' : '' }}>{{ $region }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-3">
                    <label class="form-label small text-uppercase text-muted" for="mdLocation">Location</label>
                    <select id="mdLocation" name="location_id" class="form-select form-select-sm">
                        <option value="">All Locations</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" {{ request('location_id') == $loc->id ? 'selected' : '' }}>{{ $loc->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdTag">Tag</label>
                    <select id="mdTag" name="tag" class="form-select form-select-sm">
                        <option value="">All Tags</option>
                        @foreach($tags as $t)
                            <option value="{{ $t->slug }}" {{ request('tag') == $t->slug ? 'selected' : '' }}>#{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdSource">Source</label>
                    <select id="mdSource" name="source" class="form-select form-select-sm">
                        <option value="">All Sources</option>
                        @foreach($sources as $src)
                            <option value="{{ $src }}" {{ request('source') == $src ? 'selected' : '' }}>{{ $src }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdProvenance">Provenance</label>
                    <select id="mdProvenance" name="provenance" class="form-select form-select-sm">
                        <option value="">All Origins</option>
                        <option value="real" {{ request('provenance') === 'real' ? 'selected' : '' }}>Real Only (Exclude Demo)</option>
                        <option value="manual" {{ request('provenance') === 'manual' ? 'selected' : '' }}>Manual / Contributor</option>
                        <option value="external_generated" {{ request('provenance') === 'external_generated' ? 'selected' : '' }}>External Feed Generated</option>
                        <option value="demonstration" {{ request('provenance') === 'demonstration' ? 'selected' : '' }}>Demonstration Sample</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdFrom">Date From</label>
                    <input id="mdFrom" type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdTo">Date To</label>
                    <input id="mdTo" type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-uppercase text-muted" for="mdSort">Sort By</label>
                    <select id="mdSort" name="sort" class="form-select form-select-sm">
                        <option value="latest" {{ request('sort', 'latest') === 'latest' ? 'selected' : '' }}>Newest First</option>
                        <option value="oldest" {{ request('sort') === 'oldest' ? 'selected' : '' }}>Oldest First</option>
                        <option value="price_asc" {{ request('sort') === 'price_asc' ? 'selected' : '' }}>Price: Low to High</option>
                        <option value="price_desc" {{ request('sort') === 'price_desc' ? 'selected' : '' }}>Price: High to Low</option>
                        <option value="rating_desc" {{ request('sort') === 'rating_desc' ? 'selected' : '' }}>Highest Rated</option>
                        <option value="popular" {{ request('sort') === 'popular' ? 'selected' : '' }}>Most Downloaded</option>
                    </select>
                </div>
                @if(auth()->user()->isAdmin() || auth()->user()->isContributor())
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small text-uppercase text-muted" for="mdStatus">Status</label>
                        <select id="mdStatus" name="status" class="form-select form-select-sm">
                            <option value="">Approved (Default)</option>
                            @if(auth()->user()->isContributor())
                                <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>My Drafts</option>
                            @endif
                            <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>
                @else
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small text-uppercase text-muted" for="mdYear">Year</label>
                        <select id="mdYear" name="year" class="form-select form-select-sm">
                            <option value="">All Years</option>
                            @foreach($years as $year)
                                <option value="{{ $year }}" {{ request('year') == $year ? 'selected' : '' }}>{{ $year }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2">
                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-primary-modern btn-sm"><i class="fas fa-filter"></i> Apply Filters</button>
                        <a href="{{ route('market-data.index') }}" class="btn btn-outline-modern btn-sm">Reset</a>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('market-data.export', array_merge(['format' => 'csv'], request()->query())) }}" class="btn btn-outline-modern btn-sm">
                            <i class="fas fa-file-csv text-success"></i> Export CSV
                        </a>
                        <a href="{{ route('market-data.export', array_merge(['format' => 'xlsx'], request()->query())) }}" class="btn btn-outline-modern btn-sm">
                            <i class="fas fa-file-excel text-success"></i> Export XLSX
                        </a>
                        <a href="{{ route('reports.export.pdf', request()->query()) }}" class="btn btn-outline-modern btn-sm">
                            <i class="fas fa-file-pdf text-danger"></i> Export PDF
                        </a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Data Table -->
<div class="card-modern">
    <div class="card-header-modern">
        <h5><i class="fas fa-table me-2"></i>Results ({{ $marketData->total() }} entries)</h5>
    </div>
    <div class="card-body-modern p-0">
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Dataset / Product</th>
                        <th>Category</th>
                        <th>Location</th>
                        <th>Price / Metric</th>
                        <th>Rating</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($marketData as $item)
                        <tr>
                            <td>
                                <div class="d-flex align-items-start gap-2">
                                    <x-category-thumbnail :category="$item->category->name ?? 'default'" size="38" />
                                    <div class="min-w-0">
                                        <div style="font-weight:600;">
                                            {{ $item->display_title }}
                                            <span class="badge-modern {{ $item->provenanceBadgeClass() }} ms-1" style="font-size:0.65rem;">{{ $item->provenanceLabel() }}</span>
                                        </div>
                                        <small class="text-muted">
                                            {{ $item->product->name ?? 'N/A' }}
                                            @if($item->resolvedUnit()) ({{ $item->resolvedUnit() }}) @endif
                                            &bull; {{ $item->resolvedSourceLabel() }}
                                        </small>
                                        @if($item->tags->isNotEmpty())
                                            <div class="mt-1 d-flex gap-1 flex-wrap">
                                                @foreach($item->tags->take(3) as $tag)
                                                    <span class="badge-modern badge-info" style="font-size:0.65rem;">#{{ $tag->name }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge-modern badge-primary">{{ $item->category->name ?? 'N/A' }}</span></td>
                            <td><i class="fas fa-map-marker-alt me-1" style="color:var(--danger);font-size:0.75rem;"></i>{{ $item->location->name ?? 'N/A' }}</td>
                            <td class="text-nowrap" style="font-weight:700;color:var(--primary);">{{ $item->formatMeasurement($item->price) }}</td>
                            <td class="text-nowrap">
                                @if($item->reviews_count > 0)
                                    <span style="color:#f59e0b;"><i class="fas fa-star me-1"></i>{{ number_format((float) $item->avg_rating, 1) }}</span>
                                    <small class="text-muted">({{ $item->reviews_count }})</small>
                                @else
                                    <small class="text-muted">No ratings</small>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $item->data_date->format('M d, Y') }}</td>
                            <td class="text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <a href="{{ route('market-data.show', $item) }}" class="btn btn-outline-modern btn-sm" title="Preview & Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('market-data.download', $item) }}" class="btn btn-outline-modern btn-sm" title="Download CSV">
                                        <i class="fas fa-download"></i>
                                    </a>

                                    @if(auth()->user()->isUser())
                                        <form method="POST" action="{{ route('market-data.save', $item) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn {{ isset($savedIds[$item->id]) ? 'btn-primary-modern' : 'btn-outline-modern' }} btn-sm" title="{{ isset($savedIds[$item->id]) ? 'Remove bookmark' : 'Save dataset' }}">
                                                <i class="fas fa-bookmark"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if(auth()->user()->isAdmin() || (auth()->user()->isContributor() && auth()->id() === $item->user_id))
                                        <a href="{{ route('market-data.edit', $item) }}" class="btn btn-outline-modern btn-sm" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5" style="color:var(--gray-500);">
                                <img src="{{ asset('images/market-databank/illustrations/empty-datasets.svg') }}" alt="" width="140" height="96" loading="lazy" decoding="async" class="mb-2">
                                <p class="mt-2 mb-0 fw-medium">No market data matched your filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-3">
    {{ $marketData->links('pagination::bootstrap-5') }}
</div>
@endsection
