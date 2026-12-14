@extends('layouts.app')
@section('title', 'Import Preview & Column Mapping - Market Databank')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1><i class="fas fa-table-columns me-2"></i> Import Preview & Column Mapping</h1>
        <p>Review detected columns, duplicates, and row-level validation before confirming import for <strong>{{ $batch->original_filename }}</strong>.</p>
    </div>
    <a href="{{ route('market-data.import') }}" class="btn btn-outline-modern">
        <i class="fas fa-arrow-left me-1"></i> Upload Different File
    </a>
</div>

@php
    $validCount = count($evaluation['valid_rows']);
    $dupCount = count($evaluation['duplicate_rows']);
    $invalidCount = count($evaluation['invalid_rows']);
@endphp

<div class="row g-4 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="stat-label">Total Rows</div><div class="stat-value">{{ $batch->total_rows }}</div></div>
                <div class="stat-icon bg-gradient-primary"><i class="fas fa-list-ol"></i></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="stat-label">Valid Rows</div><div class="stat-value text-success">{{ $validCount }}</div></div>
                <div class="stat-icon bg-gradient-success"><i class="fas fa-check"></i></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="stat-label">Duplicates Skipped</div><div class="stat-value text-warning">{{ $dupCount }}</div></div>
                <div class="stat-icon bg-gradient-warning"><i class="fas fa-clone"></i></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="stat-label">Invalid Rows</div><div class="stat-value text-danger">{{ $invalidCount }}</div></div>
                <div class="stat-icon bg-gradient-danger"><i class="fas fa-triangle-exclamation"></i></div>
            </div>
        </div>
    </div>
</div>

@if(!empty($evaluation['missing_mappings']))
    <div class="alert alert-modern alert-danger mb-4">
        <i class="fas fa-exclamation-triangle"></i>
        <div>Missing required column mappings: <strong>{{ implode(', ', $evaluation['missing_mappings']) }}</strong>. Map them below and click <em>Re-validate Preview</em>.</div>
    </div>
@endif

<div class="card-modern mb-4">
    <div class="card-header-modern">
        <h5><i class="fas fa-sliders me-2"></i>Step 2: Column Mapping</h5>
    </div>
    <div class="card-body-modern">
        <form method="POST" action="{{ route('market-data.import.remap', $batch) }}" class="form-modern" id="importMappingForm">
            @csrf
            <input type="hidden" name="target_status" value="{{ $targetStatus }}">
            <input type="hidden" name="default_tags" value="{{ $defaultTags }}">
            <div class="row g-3">
                @foreach($targetFields as $fieldKey => $fieldLabel)
                    <div class="col-md-4 col-lg-3">
                        <label class="form-label" style="font-size:0.8rem;">{{ $fieldLabel }}</label>
                        <select name="mapping[{{ $fieldKey }}]" class="form-select form-select-sm">
                            <option value="">-- Not Mapped --</option>
                            @foreach($headers as $colIdx => $headerName)
                                <option value="{{ $colIdx }}" {{ (string) ($columnMap[$fieldKey] ?? '') === (string) $colIdx ? 'selected' : '' }}>
                                    Col {{ $colIdx + 1 }}: {{ $headerName }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <div class="mt-3 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-outline-modern">
                    <i class="fas fa-rotate me-1"></i> Re-validate Preview
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card-modern mb-4">
    <div class="card-header-modern d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5><i class="fas fa-table me-2"></i>Row-by-Row Validation Preview (Showing {{ min(count($evaluation['preview_rows']), 100) }} of {{ count($evaluation['preview_rows']) }})</h5>
        @if($validCount > 0 && empty($evaluation['missing_mappings']))
            <form method="POST" action="{{ route('market-data.import.confirm', $batch) }}">
                @csrf
                @foreach($columnMap as $fieldKey => $colIdx)
                    <input type="hidden" name="mapping[{{ $fieldKey }}]" value="{{ $colIdx }}">
                @endforeach
                <input type="hidden" name="target_status" value="{{ $targetStatus }}">
                <input type="hidden" name="default_tags" value="{{ $defaultTags }}">
                <button type="submit" class="btn btn-primary-modern">
                    <i class="fas fa-check-double me-2"></i> Confirm & Import {{ $validCount }} Valid Rows
                </button>
            </form>
        @endif
    </div>
    <div class="card-body-modern p-0">
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Row</th>
                        <th>Status</th>
                        <th>Product</th>
                        <th>Location</th>
                        <th>Price</th>
                        <th>Date</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(array_slice($evaluation['preview_rows'], 0, 100) as $r)
                        <tr>
                            <td>#{{ $r['row_number'] }}</td>
                            <td>
                                @if($r['status'] === 'valid')
                                    <span class="badge-modern badge-success">Valid</span>
                                @elseif($r['status'] === 'duplicate')
                                    <span class="badge-modern badge-warning">Duplicate</span>
                                @else
                                    <span class="badge-modern badge-danger">Invalid</span>
                                @endif
                            </td>
                            <td>{{ $r['product_name'] }}</td>
                            <td>{{ $r['location_name'] }}</td>
                            <td class="text-nowrap">{{ $r['price'] !== null ? '₹' . number_format($r['price'], 2) : '-' }}</td>
                            <td class="text-nowrap">{{ $r['data_date'] ?? '-' }}</td>
                            <td><small class="{{ $r['status'] === 'invalid' ? 'text-danger' : 'text-muted' }}">{{ $r['reason'] }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4">No preview rows available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
