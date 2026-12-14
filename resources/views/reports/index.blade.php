@extends('layouts.app')
@section('title', 'Reports')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1><i class="fas fa-file-alt me-2 text-primary"></i> Reports</h1>
        <p>Browse approved reports, upload new documents, or export market data in CSV and PDF formats.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if(auth()->user()->isContributor() || auth()->user()->isAdmin())
            <a href="{{ route('reports.myUploads') }}" class="btn btn-outline-modern"><i class="fas fa-list-check"></i> My Uploads</a>
        @endif
        @if(auth()->user()->isAdmin())
            <a href="{{ route('reports.create') }}" class="btn btn-primary-modern"><i class="fas fa-plus"></i> New Report</a>
        @endif
    </div>
</div>

<!-- Upload Report Section for Contributors -->
@if(auth()->user()->isContributor() || auth()->user()->isAdmin())
<div class="surface-banner-teal d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">
        <div class="bg-gradient-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 3.5rem; height: 3.5rem; font-size: 1.5rem;">
            <i class="fas fa-file-upload"></i>
        </div>
        <div>
            <h3 class="h6 fw-bold mb-1" style="font-family: 'Space Grotesk Variable', sans-serif;">Upload Your Report</h3>
            <p class="mb-0 small text-muted">Share PDF, Excel, CSV, Word, or image reports with the community.</p>
        </div>
    </div>
    <a href="{{ route('reports.upload.create') }}" class="btn btn-primary-modern text-nowrap">
        <i class="fas fa-arrow-right"></i> Upload Now
    </a>
</div>

<!-- Quick Stats for Uploads -->
@php
$pendingUploads = auth()->user()->reports()->where('status', 'pending')->whereNotNull('file_size')->count();
$approvedUploads = auth()->user()->reports()->where('status', 'approved')->whereNotNull('file_size')->count();
@endphp

@if($pendingUploads > 0 || $approvedUploads > 0)
<div class="row g-3 mb-4">
    @if($pendingUploads > 0)
    <div class="col-sm-6 col-lg-4">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon bg-gradient-warning"><i class="fas fa-hourglass-end"></i></div>
                <div>
                    <div class="stat-label">Pending Review</div>
                    <div class="stat-value">{{ $pendingUploads }}</div>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($approvedUploads > 0)
    <div class="col-sm-6 col-lg-4">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon bg-gradient-success"><i class="fas fa-check-circle"></i></div>
                <div>
                    <div class="stat-label">Approved Uploads</div>
                    <div class="stat-value">{{ $approvedUploads }}</div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
@endif
@endif

{{-- Separated Reports Filter vs Market Data Exports (PR-05 clarity) --}}
<div class="card-modern mb-4">
    <div class="card-header-modern">
        <h5><i class="fas fa-sliders-h me-2 text-primary"></i>Filter Reports &amp; Generate Data Exports</h5>
    </div>
    <div class="card-body-modern">
        <form method="GET" action="{{ route('reports.index') }}" class="form-modern">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="reportTypeFilter">Reports Table Filter (Type)</label>
                    <select id="reportTypeFilter" name="type" class="form-select form-select-sm">
                        <option value="">All Report Types</option>
                        <option value="market_analysis" {{ request('type')=='market_analysis'?'selected':'' }}>Market Analysis</option>
                        <option value="price_trend" {{ request('type')=='price_trend'?'selected':'' }}>Price Trend</option>
                        <option value="demand_supply" {{ request('type')=='demand_supply'?'selected':'' }}>Demand &amp; Supply</option>
                        <option value="custom" {{ request('type')=='custom'?'selected':'' }}>Custom</option>
                    </select>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label" for="exportCatFilter">Export Category</label>
                    <select id="exportCatFilter" name="category_id" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="exportYearFilter">Export Year</label>
                    <select id="exportYearFilter" name="year" class="form-select form-select-sm">
                        <option value="">All Years</option>
                        @foreach($years as $year)
                            <option value="{{ $year }}" {{ request('year') == $year ? 'selected' : '' }}>{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="exportRegionFilter">Export Region</label>
                    <select id="exportRegionFilter" name="region" class="form-select form-select-sm">
                        <option value="">All Regions</option>
                        @foreach($regions as $region)
                            <option value="{{ $region }}" {{ request('region') == $region ? 'selected' : '' }}>{{ $region }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-lg-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-modern btn-sm flex-grow-1"><i class="fas fa-filter"></i> Apply</button>
                    <a href="{{ route('reports.index') }}" class="btn btn-outline-modern btn-sm">Reset</a>
                </div>
            </div>
        </form>

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3 pt-3 border-top">
            <span class="small text-muted">Export filtered approved market data directly:</span>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('reports.export.csv', request()->query()) }}" class="btn btn-outline-modern btn-sm">
                    <i class="fas fa-file-csv text-success"></i> Export CSV
                </a>
                <a href="{{ route('reports.export.pdf', request()->query()) }}" class="btn btn-outline-modern btn-sm">
                    <i class="fas fa-file-pdf text-danger"></i> Export PDF
                </a>
            </div>
        </div>
    </div>
</div>

<div class="card-modern">
    <div class="card-body-modern">
        <div class="table-responsive">
            <table class="table-modern">
                <thead><tr><th>Title</th><th>Type</th><th>Created By</th><th>Status</th><th>Downloads</th><th>Date</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse($reports as $report)
                        <tr>
                            <td><strong>{{ $report->title }}</strong><br><small class="text-muted">{{ Str::limit($report->description, 60) }}</small></td>
                            <td><span class="badge-modern badge-primary">{{ str_replace('_', ' ', ucfirst($report->type)) }}</span></td>
                            <td>{{ $report->user->name ?? '-' }}</td>
                            <td>
                                @if($report->status === 'pending')
                                    <span class="badge bg-warning text-dark"><i class="fas fa-hourglass-end me-1"></i> Pending</span>
                                @elseif($report->status === 'approved')
                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Approved</span>
                                @elseif($report->status === 'rejected')
                                    <span class="badge bg-danger" title="{{ $report->rejection_reason }}"><i class="fas fa-times-circle me-1"></i> Rejected</span>
                                @endif
                            </td>
                            <td>{{ $report->download_count }}</td>
                            <td>{{ $report->created_at->format('M d, Y') }}</td>
                            <td class="text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                @if($report->file_path)
                                    <a href="{{ route('reports.view', $report) }}" class="btn btn-sm btn-outline-modern" title="View"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('reports.download', $report) }}" class="btn btn-sm btn-primary-modern"><i class="fas fa-download"></i></a>
                                @endif
                                @if(auth()->user()->isAdmin())
                                    @if($report->status === 'pending')
                                        <form method="POST" action="{{ route('reports.approve', $report) }}" style="display:inline;">
                                            @csrf
                                            <button class="btn btn-sm btn-success" title="Approve" type="submit"><i class="fas fa-check"></i></button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-danger" title="Reject" data-bs-toggle="modal" data-bs-target="#rejectReportModal{{ $report->id }}"><i class="fas fa-times"></i></button>
                                    @endif
                                    <form method="POST" action="{{ route('reports.destroy', $report) }}" data-confirm="Delete this report?" style="display:inline;">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-modern text-danger" type="submit"><i class="fas fa-trash"></i></button>
                                    </form>
                                @elseif(auth()->user()->isContributor() && $report->user_id === auth()->id())
                                    <form method="POST" action="{{ route('reports.destroy', $report) }}" data-confirm="Delete this report?" style="display:inline;">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-modern text-danger" title="Delete" type="submit"><i class="fas fa-trash"></i></button>
                                    </form>
                                @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4">No reports found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $reports->links() }}</div>
    </div>
</div>
@endsection

@push('modals')
@if(auth()->user()->isAdmin())
    @foreach($reports as $report)
        @if($report->status === 'pending')
            <div class="modal fade" id="rejectReportModal{{ $report->id }}" tabindex="-1" aria-labelledby="rejectReportLabel{{ $report->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('reports.reject', $report) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="rejectReportLabel{{ $report->id }}">Reject Report</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <label class="form-label" for="reportRejectionReason{{ $report->id }}">Reason for rejection *</label>
                                <textarea id="reportRejectionReason{{ $report->id }}" name="rejection_reason" class="form-control" rows="3" required></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-modern" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger">Reject Report</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
@endif
@endpush
