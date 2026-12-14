@extends('layouts.app')
@section('title', 'Admin Audit Logs - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1><i class="fas fa-clipboard-list me-2"></i> Audit Logs</h1>
        <p>Immutable administrative and dataset activity log across the platform.</p>
    </div>
</div>

<div class="card-modern mb-4">
    <div class="card-body-modern">
        <form method="GET" action="{{ route('admin.audit-logs') }}" class="row g-2 align-items-end form-modern">
            <div class="col-12 col-md-6 col-xl-3">
                <label class="form-label" for="auditSearch">Search</label>
                <input id="auditSearch" type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Actor, action, description...">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="auditAction">Action</label>
                <select id="auditAction" name="action" class="form-select form-select-sm">
                    <option value="">All Actions</option>
                    @foreach($actions as $act)
                        <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="auditResource">Resource</label>
                <select id="auditResource" name="resource_type" class="form-select form-select-sm">
                    <option value="">All Resources</option>
                    @foreach($resourceTypes as $rt)
                        <option value="{{ $rt }}" {{ request('resource_type') === $rt ? 'selected' : '' }}>{{ $rt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="auditFrom">From</label>
                <input id="auditFrom" type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="auditTo">To</label>
                <input id="auditTo" type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
            </div>
            <div class="col-12 col-md-4 col-xl-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary-modern btn-sm flex-grow-1" aria-label="Filter logs" title="Filter logs"><i class="fas fa-filter"></i></button>
                <a href="{{ route('admin.audit-logs') }}" class="btn btn-outline-modern btn-sm" aria-label="Reset filters" title="Reset filters"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card-modern">
    <div class="card-body-modern p-0">
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Resource</th>
                        <th>Description</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="text-nowrap"><small>{{ $log->created_at->format('M d, Y H:i') }}</small></td>
                            <td>
                                <div style="font-weight:600;">{{ $log->actor_name }}</div>
                                <small class="text-muted">{{ ucfirst($log->actor_role) }}</small>
                            </td>
                            <td><span class="badge-modern badge-primary">{{ $log->action }}</span></td>
                            <td class="text-nowrap">{{ $log->resource_type ? $log->resource_type . ($log->resource_id ? ' #' . $log->resource_id : '') : '-' }}</td>
                            <td>
                                <div>{{ $log->description }}</div>
                                @if(!empty($log->metadata))
                                    <small class="text-muted">{{ json_encode($log->metadata) }}</small>
                                @endif
                            </td>
                            <td class="text-nowrap"><small class="text-muted">{{ $log->ip_address ?? '-' }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-4 text-muted">No audit events logged yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-3">{{ $logs->links('pagination::bootstrap-5') }}</div>
@endsection
