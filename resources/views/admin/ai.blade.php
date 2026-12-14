@extends('layouts.app')
@section('title', 'AI Assistant Configuration - Admin')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div class="page-header mb-0">
        <h1><i class="fas fa-brain text-primary me-2"></i>AI Assistant Configuration & Status</h1>
        <p class="text-muted mb-0">Manage AI providers, model metadata, rate limits, request telemetry, and kill-switches. API keys remain strictly server-side.</p>
    </div>
    <a href="{{ route('ai.index') }}" class="btn-outline-modern btn-sm">
        <i class="fas fa-robot me-1"></i> Open AI Assistant
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="stat-card surface-card">
            <div class="small text-muted">Active Provider</div>
            <div class="h5 fw-bold mb-0 mt-1">{{ strtoupper($activeKey) }}</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card surface-card">
            <div class="small text-muted">Global Flag</div>
            <div class="h5 fw-bold mb-0 mt-1 {{ $globallyEnabled ? 'text-success' : 'text-danger' }}">
                {{ $globallyEnabled ? 'Enabled' : 'Disabled' }}
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card surface-card">
            <div class="small text-muted">Per-User Rate Limit</div>
            <div class="h5 fw-bold mb-0 mt-1">{{ $limits['rate_limit_per_minute'] }}/min · {{ $limits['daily_user_quota'] }}/day</div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card surface-card">
            <div class="small text-muted">Bounds & Retention</div>
            <div class="h5 fw-bold mb-0 mt-1">{{ $limits['max_input_length'] }}c · {{ $limits['retention_days'] }}d</div>
        </div>
    </div>
</div>

<div class="card-modern surface-card mb-4">
    <div class="card-header-custom">
        <h6><i class="fas fa-sliders-h text-primary me-2"></i>Configured AI Providers</h6>
        <span class="badge {{ $availability['available'] ? 'bg-success' : 'bg-warning text-dark' }}">
            {{ $availability['available'] ? 'Live AI Ready' : 'Missing Key / Unavailable' }}
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-modern mb-0 align-middle">
            <thead>
                <tr>
                    <th>Provider & Model</th>
                    <th>Key Status</th>
                    <th>Requests & Tokens</th>
                    <th>Last Success / Error</th>
                    <th class="text-end">Control</th>
                </tr>
            </thead>
            <tbody>
                @foreach($statuses as $st)
                    @php($spec = $st->configSpec())
                    @php($configured = $st->isConfigured())
                    <tr>
                        <td>
                            <div class="fw-bold">
                                {{ $st->name }}
                                @if($st->provider_key === $activeKey)
                                    <span class="badge bg-primary ms-1" style="font-size:0.65rem;">Active</span>
                                @endif
                            </div>
                            <div class="small text-muted">Model: <code>{{ $st->effectiveModel() }}</code></div>
                        </td>
                        <td>
                            @if($configured)
                                <span class="badge-modern badge-success">Configured</span>
                            @else
                                <span class="badge-modern badge-danger">Missing Config</span>
                                @if(!empty($spec['key_env']))
                                    <div class="small text-muted mt-1"><code>{{ $spec['key_env'] }}</code></div>
                                @endif
                            @endif
                        </td>
                        <td class="small">
                            <div>Requests: <strong>{{ number_format($st->request_count) }}</strong></div>
                            <div class="text-muted">Tokens: {{ number_format($st->prompt_tokens_total + $st->completion_tokens_total) }}</div>
                        </td>
                        <td class="small" style="max-width:260px;">
                            <div>Last OK: {{ $st->last_success_at?->diffForHumans() ?? 'Never' }}</div>
                            @if($st->last_error)
                                <div class="text-danger text-truncate" title="{{ $st->last_error }}">{{ $st->last_error }}</div>
                            @else
                                <div class="text-muted">No recorded errors</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.ai.toggle', $st) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm {{ $st->is_enabled ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                    {{ $st->is_enabled ? 'Disable' : 'Enable' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card-modern surface-card">
    <div class="card-header-custom">
        <h6><i class="fas fa-key text-primary me-2"></i>API Security Notice</h6>
    </div>
    <div class="card-body-custom small text-muted">
        Credentials are read exclusively from <code>.env</code> via <code>config/services.php</code> and never exposed in templates or JSON endpoints. See <code>MARKET_AI_PROVIDER_SETUP.md</code> for setup instructions.
    </div>
</div>
@endsection
