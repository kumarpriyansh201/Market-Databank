@extends('layouts.app')
@section('title', 'Admin Dashboard - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1>Admin Dashboard</h1>
        <p>Monitor review workflows, provider status, and latest dataset submissions.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('admin.providers') }}" class="btn btn-outline-modern"><i class="fas fa-plug"></i> Providers</a>
        <a href="{{ route('admin.approvals') }}" class="btn btn-primary-modern"><i class="fas fa-check-double"></i> Review Approvals</a>
    </div>
</div>

<div class="row g-3 g-lg-4 mb-4">
    <div class="col-sm-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Approved Datasets</div>
                    <div class="stat-value">{{ $stats['total_datasets'] }}</div>
                </div>
                <div class="stat-icon bg-gradient-success"><i class="fas fa-check-circle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Pending Approvals</div>
                    <div class="stat-value">{{ $stats['pending_approvals'] }}</div>
                </div>
                <div class="stat-icon bg-gradient-warning"><i class="fas fa-hourglass-half"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Rejected Datasets</div>
                    <div class="stat-value">{{ $stats['rejected_datasets'] }}</div>
                </div>
                <div class="stat-icon bg-gradient-danger"><i class="fas fa-times-circle"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="card-modern">
    <div class="card-header-modern">
        <h5><i class="fas fa-table me-2 text-primary"></i>Latest Submissions</h5>
        <a href="{{ route('admin.approvals') }}" class="btn btn-sm btn-outline-modern">Manage All</a>
    </div>
    <div class="card-body-modern p-0">
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Contributor</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">View</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentData as $item)
                        <tr>
                            <td class="fw-semibold">{{ $item->product->name ?? '-' }}</td>
                            <td>{{ $item->user->name ?? '-' }}</td>
                            <td>
                                @php($sClass = $item->status === 'approved' ? 'badge-success' : ($item->status === 'rejected' ? 'badge-danger' : ($item->status === 'draft' ? 'badge-info' : 'badge-warning')))
                                <span class="badge-modern {{ $sClass }}">{{ ucfirst($item->status) }}</span>
                            </td>
                            <td class="text-nowrap">{{ optional($item->data_date)->format('M d, Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('market-data.show', $item) }}" class="btn btn-sm btn-outline-modern" aria-label="View dataset"><i class="fas fa-eye"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4 text-muted">No submissions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
