@extends('layouts.app')
@section('title', 'Market Providers & Feeds - Admin')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div class="page-header mb-0">
        <h1><i class="fas fa-plug text-primary me-2"></i>External Market Providers</h1>
        <p class="text-muted mb-0">Monitor provider health, cache freshness, API key readiness, licensing, and manual sync controls. API secrets never leave server configuration.</p>
    </div>
    <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">
        <i class="fas fa-broadcast-tower me-1"></i> View Live Markets
    </a>
</div>

<div class="card-modern surface-card mb-4">
    <div class="card-header-custom">
        <h6><i class="fas fa-server me-2 text-primary"></i>Configured Integrations ({{ $providers->count() }})</h6>
        <span class="small text-muted">The GitHub scheduler must be configured and running separately; an Artisan schedule definition alone does not execute jobs.</span>
    </div>
    <div class="card-body-custom border-bottom">
        <h6 class="mb-2">Hosted feature gates <small class="text-muted">(environment-managed; this console cannot override security or license gates)</small></h6>
        <div class="d-flex flex-wrap gap-2">
            @foreach($hostedFeatureGates as $gate => $enabled)
                <span class="badge-modern {{ $enabled ? 'badge-approved' : 'badge-pending' }}">{{ $gate }}: {{ $enabled ? 'Ready' : 'Off / incomplete configuration' }}</span>
            @endforeach
        </div>
        @if($providerGates->isNotEmpty())
            <div class="small text-muted mt-3 mb-1">Individual provider opt-ins</div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($providerGates as $gate)
                    <span class="badge-modern {{ $gate['enabled'] ? 'badge-approved' : 'badge-pending' }}">
                        {{ $gate['provider']?->name ?? $gate['key'] }}: {{ $gate['enabled'] ? 'Opted in' : 'Off' }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-modern mb-0 align-middle">
            <thead>
                <tr>
                    <th>Provider</th>
                    <th>Categories & Export</th>
                    <th>Config & Key</th>
                    <th>Sync & Freshness</th>
                    <th>Rate Limit / Last Error</th>
                    <th class="text-end">Controls</th>
                </tr>
            </thead>
            <tbody>
                @foreach($providers as $provider)
                    @php($cap = $capabilities[$provider->provider_key] ?? [])
                    @php($configured = $provider->isConfigured())
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $provider->name }}</div>
                            <div class="small text-muted"><code>{{ $provider->provider_key }}</code> · every {{ $provider->refresh_interval_minutes }}m</div>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1 mb-1">
                                @foreach(($provider->supported_categories ?? []) as $cat)
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size:0.7rem;">{{ $cat }}</span>
                                @endforeach
                            </div>
                            <span class="badge-modern {{ $provider->allowsExport() ? 'badge-approved' : 'badge-pending' }}">
                                {{ $provider->allowsExport() ? 'Export Permitted' : ($provider->allowsPublicDisplay() ? 'Display Only' : 'Auth Evaluation Only') }}
                            </span>
                            <div class="small text-muted mt-1">{{ $provider->licensingStatusLabel() }}</div>
                            @if(config('hosted_demo.enabled'))
                                <div class="small mt-1 {{ $provider->hosted_gate_enabled && $provider->production_sync_permitted ? 'text-success' : 'text-warning' }}">
                                    Hosted gate: {{ $provider->hosted_gate_enabled ? 'open' : 'closed' }} · Production sync: {{ $provider->production_sync_permitted ? 'permitted' : 'blocked' }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if(!$provider->requires_key)
                                <span class="badge-modern badge-approved">Keyless Ready</span>
                            @elseif($configured)
                                <span class="badge-modern badge-approved">Key Configured</span>
                            @else
                                <span class="badge-modern badge-rejected">Missing Key</span>
                                @if(!empty($provider->metadata['key_env']))
                                    <div class="small text-muted mt-1"><code>{{ $provider->metadata['key_env'] }}</code></div>
                                @endif
                            @endif
                        </td>
                        <td>
                            <div class="small fw-semibold">{{ $provider->cacheFreshnessLabel() }}</div>
                            <div class="small text-muted">
                                Last Sync: {{ $provider->last_synced_at?->format('M d H:i') ?? 'Never' }}
                            </div>
                            @if($provider->last_failed_at)
                                <div class="small text-danger">Last Failure: {{ $provider->last_failed_at->diffForHumans() }} ({{ $provider->consecutive_failures }})</div>
                            @endif
                        </td>
                        <td style="max-width: 240px;">
                            <div class="small">
                                Quota Cap: {{ $cap['rate_limit_per_minute'] ?? '—' }}/min
                                @if($provider->rate_limit_remaining !== null)
                                    · Remaining: <strong>{{ $provider->rate_limit_remaining }}</strong>
                                @endif
                            </div>
                            @if($provider->last_error)
                                <div class="small text-danger text-truncate" title="{{ $provider->last_error }}">{{ $provider->last_error }}</div>
                            @else
                                <div class="small text-muted">No recent errors</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <form method="POST" action="{{ route('admin.providers.toggle', $provider) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $provider->is_enabled ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                        {{ $provider->is_enabled ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.providers.sync', $provider) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-primary-modern"
                                            {{ (!$provider->is_enabled || !$configured || !$provider->hosted_gate_enabled || !$provider->production_sync_permitted) ? 'disabled' : '' }}>
                                        <i class="fas fa-sync-alt me-1"></i> Sync Now
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card-modern surface-card">
    <div class="card-header-custom">
        <h6><i class="fas fa-key me-2 text-primary"></i>API Registration & Documentation Reference</h6>
    </div>
    <div class="card-body-custom small text-muted">
        API credentials must only be configured via environment variables in <code>.env</code> (see <code>.env.example</code> and <code>MARKET_DATA_PROVIDER_SETUP.md</code>). Never commit API keys to source control.
    </div>
</div>
@endsection
