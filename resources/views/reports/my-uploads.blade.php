@extends('layouts.app')
@section('title', 'My Uploaded Reports - Market Databank')

@section('content')
<div class="surface-hero-banner surface-hero-teal mb-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div class="d-flex align-items-center gap-3">
        <i class="fas fa-list-check fa-2x"></i>
        <div>
            <h1 class="h4 fw-bold mb-1" style="font-family:'Space Grotesk Variable',sans-serif;">My Uploaded Reports</h1>
            <p class="mb-0 small opacity-75">Track and manage your submitted report files.</p>
        </div>
    </div>
    <a href="{{ route('reports.upload.create') }}" class="btn btn-light fw-semibold text-dark">
        <i class="fas fa-plus me-1"></i> New Upload
    </a>
</div>

@if($reports->count() > 0)
    <div class="d-grid gap-3">
        @foreach($reports as $report)
            <div class="card-modern surface-card">
                <div class="card-body-modern">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg-8">
                            <div class="d-flex align-items-start gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width:3rem;height:3rem;background:rgba(13,148,136,0.12);color:var(--primary);font-size:1.35rem;">
                                    @if ($report->file_extension === 'pdf')
                                        <i class="fas fa-file-pdf"></i>
                                    @elseif (in_array($report->file_extension, ['xlsx', 'xls']))
                                        <i class="fas fa-file-excel"></i>
                                    @elseif ($report->file_extension === 'csv')
                                        <i class="fas fa-file-csv"></i>
                                    @elseif ($report->file_extension === 'docx')
                                        <i class="fas fa-file-word"></i>
                                    @else
                                        <i class="fas fa-file-image"></i>
                                    @endif
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <h3 class="h6 fw-bold mb-1" style="font-family:'Space Grotesk Variable',sans-serif;">{{ $report->title }}</h3>
                                    @if($report->description)
                                        <p class="small text-muted mb-2">{{ Str::limit($report->description, 110) }}</p>
                                    @endif
                                    <div class="d-flex flex-wrap gap-3 small text-muted">
                                        <span><i class="fas fa-file text-primary me-1"></i>{{ $report->original_filename }}</span>
                                        <span><i class="fas fa-database text-primary me-1"></i>{{ $report->formatted_file_size }}</span>
                                        <span><i class="fas fa-calendar text-primary me-1"></i>{{ $report->created_at->format('M d, Y') }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-4 d-flex flex-column align-items-lg-end gap-2">
                            @if($report->status === 'pending')
                                <span class="badge-modern badge-pending"><i class="fas fa-hourglass-end"></i> {{ $report->status_label }}</span>
                            @elseif($report->status === 'approved')
                                <span class="badge-modern badge-approved"><i class="fas fa-check-circle"></i> {{ $report->status_label }}</span>
                            @else
                                <span class="badge-modern badge-rejected"><i class="fas fa-times-circle"></i> {{ $report->status_label }}</span>
                            @endif

                            @if($report->status === 'rejected' && $report->rejection_reason)
                                <div class="alert alert-danger py-2 px-3 small mb-0 w-100">
                                    <strong>Rejection Reason:</strong> {{ $report->rejection_reason }}
                                </div>
                            @endif

                            <div class="d-flex flex-wrap gap-2 w-100 justify-content-lg-end">
                                <a href="{{ route('reports.upload.download', $report) }}" class="btn btn-primary-modern btn-sm">
                                    <i class="fas fa-download"></i> Download
                                </a>
                                @if($report->status === 'pending')
                                    <form action="{{ route('reports.upload.destroy', $report) }}" method="POST" class="d-inline" data-confirm="Delete this report? This action cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4">{{ $reports->links() }}</div>
@else
    <div class="card-modern surface-card p-5 text-center">
        <div class="text-muted mb-3" style="font-size:3.25rem;opacity:0.4;"><i class="fas fa-inbox"></i></div>
        <h3 class="h5 fw-bold mb-2" style="font-family:'Space Grotesk Variable',sans-serif;">No Reports Yet</h3>
        <p class="text-muted mx-auto mb-4" style="max-width:400px;">You haven't uploaded any reports yet. Start sharing insights with the community.</p>
        <a href="{{ route('reports.upload.create') }}" class="btn btn-primary-modern">
            <i class="fas fa-cloud-arrow-up"></i> Upload First Report
        </a>
    </div>
@endif
@endsection
