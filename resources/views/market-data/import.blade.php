@extends('layouts.app')
@section('title', 'Bulk Dataset Import - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1><i class="fas fa-file-excel me-2"></i> Bulk Dataset Import</h1>
        <p>Upload CSV or XLSX spreadsheets, map columns, preview validation & duplicate checks, and import safely.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('market-data.import.template') }}" class="btn btn-outline-modern">
            <i class="fas fa-download me-1"></i> Sample CSV Template
        </a>
        <a href="{{ route('market-data.create') }}" class="btn btn-outline-modern">
            <i class="fas fa-plus me-1"></i> Single Entry Form
        </a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card-modern">
            <div class="card-header-modern">
                <h5><i class="fas fa-upload me-2"></i>Step 1: Upload Spreadsheet</h5>
            </div>
            <div class="card-body-modern">
                <form method="POST" action="{{ route('market-data.import.preview') }}" enctype="multipart/form-data" class="form-modern">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="importFile">Spreadsheet File (.csv or .xlsx, max 5 MB, up to 1,000 rows) *</label>
                        <input type="file" id="importFile" name="file" class="form-control" accept=".csv,.xlsx" required>
                        @error('file') <small class="text-danger">{{ $message }}</small> @enderror
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="targetStatus">Import Target Status</label>
                            <select id="targetStatus" name="target_status" class="form-select">
                                <option value="pending">{{ auth()->user()->isAdmin() ? 'Publish Approved' : 'Submit for Approval (Pending)' }}</option>
                                <option value="draft">Save as Draft</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="defaultTags">Default Tags (optional)</label>
                            <input type="text" id="defaultTags" name="default_tags" class="form-control" value="{{ old('default_tags') }}" placeholder="e.g. Q1, survey, india">
                        </div>
                    </div>

                    <div class="alert-info-surface mb-4" style="background:#eff6ff;border-radius:10px;padding:1rem;font-size:0.85rem;color:#1e40af;">
                        <strong>Required columns:</strong> <code>product</code>, <code>location</code>, <code>price</code>, <code>demand_level</code> (1–5), <code>supply_level</code> (1–5), <code>data_date</code>.
                        <div class="mt-1">Optional: <code>title</code>, <code>description</code>, <code>category</code>, <code>min_price</code>, <code>max_price</code>, <code>source</code>, <code>source_url</code>, <code>notes</code>, <code>tags</code>.</div>
                    </div>

                    <button type="submit" class="btn btn-primary-modern">
                        <i class="fas fa-magnifying-glass me-2"></i> Parse & Preview Import
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card-modern">
            <div class="card-header-modern">
                <h5><i class="fas fa-history me-2"></i>Recent Import Batches</h5>
            </div>
            <div class="card-body-modern p-0">
                <div class="table-responsive">
                    <table class="table-modern">
                        <thead>
                            <tr>
                                <th>File</th>
                                <th>Status</th>
                                <th>Imported / Skipped</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentBatches as $b)
                                <tr>
                                    <td>
                                        <div style="font-weight:600;word-break:break-word;">{{ $b->original_filename }}</div>
                                        <small class="text-muted">{{ $b->created_at->diffForHumans() }} ({{ $b->total_rows }} rows)</small>
                                    </td>
                                    <td>
                                        <span class="badge-modern {{ $b->status === 'completed' ? 'badge-success' : 'badge-warning' }}">
                                            {{ ucfirst($b->status) }}
                                        </span>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="text-success fw-semibold">{{ $b->imported_rows }}</span> /
                                        <span class="text-muted">{{ $b->skipped_duplicates + $b->failed_rows }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted">No import batches yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
