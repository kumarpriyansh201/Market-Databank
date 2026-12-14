@extends('layouts.app')
@section('title', 'Personal Watchlist - Market Databank')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div class="page-header mb-0">
        <h1><i class="fas fa-star text-warning me-2"></i>Personal Market Watchlist</h1>
        <p class="text-muted mb-0">Track external market assets separately from your saved community datasets.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">
            <i class="fas fa-broadcast-tower me-1"></i> Live Markets
        </a>
        <a href="{{ route('alerts.index') }}" class="btn-primary-modern btn-sm">
            <i class="fas fa-bell me-1"></i> Price Alerts
        </a>
    </div>
</div>

<!-- Quick Add -->
<div class="card-modern surface-card mb-4">
    <div class="card-body-custom">
        <form method="POST" action="{{ route('watchlist.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-9">
                <label class="form-label small fw-semibold mb-1">Add Market Asset to Watchlist</label>
                <select name="market_asset_id" class="form-select form-select-sm" required>
                    <option value="">Choose an asset...</option>
                    @foreach($availableAssets as $assetOption)
                        <option value="{{ $assetOption->id }}">{{ $assetOption->symbol }} — {{ $assetOption->name }} ({{ $assetOption->categoryLabel() }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn-primary-modern btn-sm w-100">
                    <i class="fas fa-plus me-1"></i> Add to Watchlist
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Watchlist Table -->
<div class="card-modern surface-card">
    <div class="card-header-custom">
        <h6><i class="fas fa-list me-2 text-primary"></i>Watched Assets ({{ $items->count() }})</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-modern mb-0 align-middle">
            <thead>
                <tr>
                    <th>Asset</th>
                    <th>Type</th>
                    <th>Latest Price</th>
                    <th>Change</th>
                    <th>Freshness</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $entry)
                    @php($asset = $entry->asset)
                    @php($q = $asset?->latestQuote)
                    <tr>
                        <td>
                            <a href="{{ route('markets.show', $asset->symbol) }}" class="fw-bold text-decoration-none">
                                {{ $asset->symbol }}
                            </a>
                            <div class="small text-muted">{{ $asset->name }}</div>
                        </td>
                        <td>
                            <span class="badge-modern bg-secondary-subtle text-secondary-emphasis">{{ $asset->instrumentTypeLabel() }}</span>
                        </td>
                        <td class="fw-bold">{{ $asset->formatPrice($q?->price) }}</td>
                        <td>
                            @if($q && $q->percentage_change !== null)
                                <span class="fw-semibold {{ $q->percentage_change >= 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $q->percentage_change >= 0 ? '+' : '' }}{{ number_format($q->percentage_change, 2) }}%
                                </span>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge-modern {{ $q ? $q->freshnessBadgeClass() : 'badge-rejected' }}">
                                {{ $q ? $q->freshnessLabel() : 'Unavailable' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('markets.show', $asset->symbol) }}" class="btn btn-sm btn-outline-modern">Details</a>
                                <form method="POST" action="{{ route('watchlist.destroy', $entry) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <img src="{{ asset('images/market-databank/illustrations/empty-watchlist.svg') }}" alt="" width="140" height="96" loading="lazy" decoding="async" class="mb-2">
                            <div class="fw-medium">Your watchlist is empty. Browse <a href="{{ route('markets.index') }}">Live Markets</a> to add assets.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
