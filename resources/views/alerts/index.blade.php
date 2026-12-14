@extends('layouts.app')
@section('title', 'Price Alerts - Market Databank')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div class="page-header mb-0">
        <h1><i class="fas fa-bell text-primary me-2"></i>Price Threshold Alerts</h1>
        <p class="text-muted mb-0">Receive in-app notifications when sufficiently fresh external quotes cross your price targets.</p>
    </div>
    <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">
        <i class="fas fa-broadcast-tower me-1"></i> Live Markets
    </a>
</div>

<!-- Create Alert Form -->
<div class="card-modern surface-card mb-4">
    <div class="card-header-custom">
        <h6><i class="fas fa-plus-circle text-primary me-2"></i>Create New Price Alert</h6>
    </div>
    <div class="card-body-custom">
        <form method="POST" action="{{ route('alerts.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-lg-4 col-md-6">
                <label class="form-label small fw-semibold mb-1">Market Asset</label>
                <select name="market_asset_id" class="form-select form-select-sm" required>
                    <option value="">Select asset...</option>
                    @foreach($assets as $asset)
                        <option value="{{ $asset->id }}">
                            {{ $asset->symbol }} — {{ $asset->name }} ({{ $asset->latestQuote?->price !== null ? $asset->formatPrice($asset->latestQuote->price) : 'Unavailable' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label small fw-semibold mb-1">Condition</label>
                <select name="condition" class="form-select form-select-sm" required>
                    <option value="above">Above (&ge;)</option>
                    <option value="below">Below (&le;)</option>
                </select>
            </div>
            <div class="col-lg-2 col-md-4">
                <label class="form-label small fw-semibold mb-1">Target Price</label>
                <input type="number" step="0.0001" min="0.0001" name="target_price" class="form-control form-control-sm" required placeholder="e.g. 92.50">
            </div>
            <div class="col-lg-2 col-md-4">
                <label class="form-label small fw-semibold mb-1">Cooldown (mins)</label>
                <input type="number" min="5" max="1440" name="cooldown_minutes" class="form-control form-control-sm" value="60">
            </div>
            <div class="col-lg-2 col-md-4">
                <button type="submit" class="btn-primary-modern btn-sm w-100">Save Alert</button>
            </div>
            <div class="col-12 pt-1">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="notifyEmailOptIn" name="notify_email" value="1" {{ auth()->user()->hasVerifiedEmail() ? '' : 'disabled' }}>
                    <label class="form-check-label small text-muted" for="notifyEmailOptIn">
                        Also send optional email alert to verified address (explicit opt-in; respects cooldown)
                        @if(!auth()->user()->hasVerifiedEmail())
                            <span class="text-warning">(Verify email first to enable)</span>
                        @endif
                    </label>
                </div>
            </div>
        </form>
        <div class="small text-muted mt-2">
            <i class="fas fa-shield-alt me-1"></i>
            Note: Alerts evaluate only against sufficiently fresh quotes (never stale/unavailable prices) and respect cooldown intervals to prevent notification spam. In-app notifications appear under <a href="{{ route('notifications') }}">Notifications</a>.
        </div>
    </div>
</div>

<!-- Active & Paused Alerts -->
<div class="card-modern surface-card">
    <div class="card-header-custom">
        <h6><i class="fas fa-sliders-h me-2 text-primary"></i>Configured Alerts ({{ $alerts->count() }})</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-modern mb-0 align-middle">
            <thead>
                <tr>
                    <th>Asset</th>
                    <th>Condition</th>
                    <th>Current Quote</th>
                    <th>Status</th>
                    <th>Triggers</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($alerts as $alert)
                    @php($asset = $alert->asset)
                    @php($q = $asset?->latestQuote)
                    <tr>
                        <td>
                            <a href="{{ route('markets.show', $asset->symbol) }}" class="fw-bold text-decoration-none">{{ $asset->symbol }}</a>
                            <div class="small text-muted">{{ $asset->name }}</div>
                        </td>
                        <td>
                            <span class="fw-semibold">{{ $alert->condition === 'above' ? 'Above (≥)' : 'Below (≤)' }}</span>
                            {{ $asset->formatPrice($alert->target_price) }}
                            <div class="small text-muted">Cooldown: {{ $alert->cooldown_minutes }}m</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $asset->formatPrice($q?->price) }}</div>
                            <div class="small text-muted">{{ $q ? $q->freshnessLabel() : 'Unavailable' }}</div>
                        </td>
                        <td>
                            <span class="badge-modern {{ $alert->is_active ? 'badge-approved' : 'badge-pending' }}">
                                {{ $alert->is_active ? 'Active' : 'Paused' }}
                            </span>
                            <div style="font-size:0.70rem;" class="text-muted mt-1">
                                {{ $alert->notify_email ? 'In-App + Email Opt-In' : 'In-App Only' }}
                            </div>
                        </td>
                        <td class="small">
                            <div>{{ $alert->trigger_count }} time(s)</div>
                            <div class="text-muted">{{ $alert->last_triggered_at?->diffForHumans() ?? 'Never' }}</div>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <form method="POST" action="{{ route('alerts.toggle', $alert) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-modern">
                                        {{ $alert->is_active ? 'Pause' : 'Activate' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('alerts.destroy', $alert) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">No price alerts created yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
