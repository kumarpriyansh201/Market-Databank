@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', 'Market News - Market Databank')

@push('styles')
    @include('markets.partials._styles')
@endpush

@section('content')
<div class="{{ auth()->check() ? '' : 'container py-4' }}">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div class="page-header mb-0">
            <h1><i class="fas fa-newspaper text-primary me-2"></i>Financial & Market News</h1>
            <p class="text-muted mb-0">
                Curated headlines & short summaries via official publisher RSS feeds with publisher attribution.
                @if($newsProvider?->last_synced_at)
                    <span class="ms-1">Last updated: <strong>{{ $newsProvider->last_synced_at->diffForHumans() }}</strong></span>
                @endif
            </p>
        </div>
        <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">
            <i class="fas fa-broadcast-tower me-1"></i> Live Markets
        </a>
    </div>

    @if($newsProvider && $newsProvider->last_error)
        <div class="alert alert-warning surface-card small mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i>
            News feed refresh encountered an issue during the last run; showing previously stored articles.
        </div>
    @endif

    <!-- Category Filters -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('news.index', array_merge(request()->except(['category', 'page']), ['category' => 'all'])) }}"
           class="btn btn-sm {{ $selectedCategory === 'all' ? 'btn-primary-modern' : 'btn-outline-modern' }}">
            All News
        </a>
        @foreach($categories as $catKey => $catLabel)
            <a href="{{ route('news.index', array_merge(request()->except(['category', 'page']), ['category' => $catKey])) }}"
               class="btn btn-sm {{ $selectedCategory === $catKey ? 'btn-primary-modern' : 'btn-outline-modern' }}">
                {{ $catLabel }}
            </a>
        @endforeach
    </div>

    <!-- Search -->
    <div class="card-modern surface-card mb-4">
        <div class="card-body-custom">
            <form method="GET" action="{{ route('news.index') }}" class="row g-2 align-items-end">
                <input type="hidden" name="category" value="{{ $selectedCategory }}">
                <div class="col-lg-9 col-md-8">
                    <label class="form-label small fw-semibold mb-1">Search Headlines or Publishers</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ $search }}" placeholder="Search stocks, RBI, inflation, gold, wheat, crypto...">
                </div>
                <div class="col-lg-3 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn-primary-modern btn-sm flex-grow-1">Search</button>
                    <a href="{{ route('news.index') }}" class="btn-outline-modern btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- News Grid -->
    <div class="row g-4 mb-4">
        @forelse($articles as $article)
            @php
                $safeSummaryText = html_entity_decode((string) $article->summary, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $newsFallback = match ($article->category) {
                    'cryptocurrency' => 'cryptocurrency.svg',
                    'commodities' => 'commodities-metals.svg',
                    'agriculture' => 'agriculture-mandi.svg',
                    'stock_market' => 'stock-markets.svg',
                    default => 'market-news.svg',
                };
                $fallbackUrl = asset('images/market-databank/categories/' . $newsFallback);
            @endphp
            <div class="col-md-6 col-lg-4">
                <div class="card-modern surface-card h-100 d-flex flex-column">
                    <div class="position-relative" style="height:165px;overflow:hidden;background:#0f172a;">
                        @if($article->image_url)
                            <img src="{{ $article->image_url }}"
                                 alt="{{ $article->title }}"
                                 width="480"
                                 height="270"
                                 loading="lazy"
                                 decoding="async"
                                 data-fallback-src="{{ $fallbackUrl }}"
                                 class="w-100 h-100"
                                 style="object-fit:cover;">
                            <span class="d-none position-absolute bottom-0 start-0 m-2 badge bg-dark bg-opacity-75 text-light fw-normal" style="font-size:0.65rem;">
                                Illustrative Category Graphic
                            </span>
                        @else
                            <img src="{{ $fallbackUrl }}"
                                 alt=""
                                 width="480"
                                 height="270"
                                 loading="lazy"
                                 decoding="async"
                                 class="w-100 h-100"
                                 style="object-fit:cover;">
                            <span class="position-absolute bottom-0 start-0 m-2 badge bg-dark bg-opacity-75 text-light fw-normal" style="font-size:0.65rem;">
                                Illustrative Category Graphic
                            </span>
                        @endif
                    </div>
                    <div class="card-body-custom d-flex flex-column flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <span class="badge-modern badge-primary">{{ $article->categoryLabel() }}</span>
                            @if($article->isRecentWithin24Hours())
                                <span class="badge bg-info-subtle text-info-emphasis" style="font-size:0.7rem;">Recent</span>
                            @endif
                        </div>

                        <h6 class="fw-bold mb-2" style="line-height:1.4;">
                            <a href="{{ $article->url }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                                {{ $article->title }}
                            </a>
                        </h6>

                        @if($article->summary)
                            <p class="small text-muted flex-grow-1 mb-3">{{ $safeSummaryText }}</p>
                        @else
                            <div class="flex-grow-1"></div>
                        @endif

                        <div class="d-flex justify-content-between align-items-center pt-2 border-top small text-muted">
                            <span class="fw-semibold">{{ $article->publisher }}</span>
                            <span>{{ $article->published_at?->format('M d, Y H:i') ?? '—' }}</span>
                        </div>
                        <a href="{{ $article->url }}" target="_blank" rel="noopener noreferrer" class="btn-outline-modern btn-sm mt-2 w-100">
                            Read Original Article <i class="fas fa-external-link-alt ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card-modern surface-card p-4 text-center text-muted">
                    No news articles found for the selected filter.
                </div>
            </div>
        @endforelse
    </div>

    <div class="mb-4">
        {{ $articles->links() }}
    </div>

    <div class="alert alert-light surface-card market-disclaimer mb-0">
        <i class="fas fa-info-circle text-primary me-2"></i>
        <strong>Copyright & Attribution Notice:</strong> Only headlines, short summaries, and direct links to original publishers are displayed. Full article content remains on the respective publisher's domain.
    </div>
</div>
@endsection
