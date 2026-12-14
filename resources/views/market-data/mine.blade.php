@extends('layouts.app')
@section('title', 'My Datasets - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1>My Datasets</h1>
        <p>Manage your drafts, submissions, and approved datasets.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('market-data.import') }}" class="btn btn-outline-modern"><i class="fas fa-file-excel me-1"></i> Bulk Import</a>
        <a href="{{ route('market-data.create') }}" class="btn btn-primary-modern"><i class="fas fa-upload me-1"></i> Upload Dataset</a>
    </div>
</div>

<div class="card-modern mb-4">
    <div class="card-body-modern">
        <form method="GET" class="row g-3 align-items-end form-modern">
            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="Title or product name">
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Approved</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                </select>
            </div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary-modern w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card-modern">
    <div class="card-body-modern p-0">
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Dataset / Product</th>
                        <th>Status</th>
                        <th>Price</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($datasets as $dataset)
                        <tr>
                            <td>
                                <div style="font-weight:600;">{{ $dataset->display_title }}</div>
                                <small class="text-muted">{{ $dataset->product->name ?? '-' }} &bull; {{ $dataset->location->name ?? '-' }}</small>
                                @if($dataset->tags->isNotEmpty())
                                    <div class="mt-1 d-flex gap-1 flex-wrap">
                                        @foreach($dataset->tags as $tag)
                                            <span class="badge-modern badge-info">#{{ $tag->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                @php
                                    $badgeClass = match($dataset->status) {
                                        'approved' => 'badge-success',
                                        'rejected' => 'badge-danger',
                                        'draft' => 'badge-info',
                                        default => 'badge-warning',
                                    };
                                @endphp
                                <span class="badge-modern {{ $badgeClass }}">{{ ucfirst($dataset->status) }}</span>
                                @if($dataset->status === 'rejected' && $dataset->rejection_reason)
                                    <div><small class="text-danger">{{ Str::limit($dataset->rejection_reason, 45) }}</small></div>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $dataset->formatMeasurement($dataset->price) }}</td>
                            <td class="text-nowrap">{{ optional($dataset->data_date)->format('M d, Y') }}</td>
                            <td class="text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('market-data.show', $dataset) }}" class="btn btn-outline-modern btn-sm" title="View"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('market-data.edit', $dataset) }}" class="btn btn-outline-modern btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                                    @if(in_array($dataset->status, ['draft', 'rejected'], true))
                                        <form method="POST" action="{{ route('market-data.submit', $dataset) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-primary-modern btn-sm" title="Submit for approval"><i class="fas fa-paper-plane"></i></button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('market-data.destroy', $dataset) }}" class="d-inline" data-confirm="Delete this dataset?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-modern btn-sm text-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4">No datasets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-3">{{ $datasets->links('pagination::bootstrap-5') }}</div>
@endsection
