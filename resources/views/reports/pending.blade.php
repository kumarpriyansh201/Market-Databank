@extends('layouts.app')
@section('title', 'Pending Report Approvals - Market Databank')

@section('content')
<div class="surface-hero-banner surface-hero-danger mb-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div class="d-flex align-items-center gap-3">
        <i class="fas fa-clipboard-check fa-2x"></i>
        <div>
            <h1 class="h4 fw-bold mb-1" style="font-family:'Space Grotesk Variable',sans-serif;">Pending Report Approvals</h1>
            <p class="mb-0 small opacity-75">Review and approve or reject uploaded reports from contributors.</p>
        </div>
    </div>
    <a href="{{ route('admin.approvals') }}" class="btn btn-outline-light btn-sm">
        <i class="fas fa-arrow-left me-1"></i> Data Approvals
    </a>
</div>

@if($pendingReports->count() > 0)
    <div class="d-grid gap-4">
        @foreach($pendingReports as $report)
            <div class="card-modern surface-card">
                <div class="card-header-modern" style="background: rgba(245, 158, 11, 0.14);">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-hourglass-end text-warning"></i>
                        <span class="fw-bold small text-uppercase">Pending Review</span>
                        <span class="small text-muted">&middot; Uploaded {{ $report->created_at->diffForHumans() }}</span>
                    </div>
                    <span class="badge-modern badge-warning">{{ strtoupper($report->file_extension ?: 'FILE') }}</span>
                </div>

                <div class="card-body-modern">
                    <div class="row g-4 mb-4">
                        <div class="col-lg-7">
                            <div class="d-flex align-items-start gap-3">
                                <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width:3.25rem;height:3.25rem;background:rgba(13,148,136,0.12);color:var(--primary);font-size:1.5rem;">
                                    @php($ext = $report->file_extension)
                                    @if ($ext === 'pdf')
                                        <i class="fas fa-file-pdf"></i>
                                    @elseif (in_array($ext, ['xlsx', 'xls'], true))
                                        <i class="fas fa-file-excel"></i>
                                    @elseif ($ext === 'csv')
                                        <i class="fas fa-file-csv"></i>
                                    @elseif ($ext === 'docx')
                                        <i class="fas fa-file-word"></i>
                                    @else
                                        <i class="fas fa-file-image"></i>
                                    @endif
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <h3 class="h6 fw-bold mb-1" style="font-family:'Space Grotesk Variable',sans-serif;">{{ $report->title }}</h3>
                                    @if($report->description)
                                        <p class="small text-muted mb-3">{{ $report->description }}</p>
                                    @endif
                                    <div class="row g-2 small">
                                        <div class="col-sm-6">
                                            <div class="p-2 rounded border surface-subtle">
                                                <div class="text-muted fw-semibold" style="font-size:0.72rem;text-transform:uppercase;">File Name</div>
                                                <div class="fw-medium text-break">{{ $report->original_filename ?? basename($report->file_path ?? '') }}</div>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="p-2 rounded border surface-subtle">
                                                <div class="text-muted fw-semibold" style="font-size:0.72rem;text-transform:uppercase;">File Size</div>
                                                <div class="fw-medium">{{ $report->file_size ? $report->formatted_file_size : 'N/A' }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-5 d-flex flex-column justify-content-between gap-3">
                            <div class="p-3 rounded-3 border surface-subtle">
                                <div class="text-muted fw-semibold mb-2" style="font-size:0.72rem;text-transform:uppercase;">Submitted By</div>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="user-avatar">{{ strtoupper(substr($report->user?->name ?? 'U', 0, 1)) }}</div>
                                    <div class="min-w-0">
                                        <div class="fw-semibold">{{ $report->user?->name ?? 'Unknown User' }}</div>
                                        <div class="small text-muted text-break">{{ $report->user?->email ?? '' }}</div>
                                    </div>
                                </div>
                            </div>
                            <a href="{{ route('reports.upload.download', $report) }}" class="btn btn-primary-modern w-100">
                                <i class="fas fa-download"></i> Download &amp; Preview
                            </a>
                        </div>
                    </div>

                    <div class="border-top pt-3 d-flex flex-wrap gap-2">
                        <form action="{{ route('reports.approve', $report) }}" method="POST" class="flex-grow-1" data-confirm="Approve this report?">
                            @csrf
                            <button type="submit" class="btn btn-success w-100 fw-semibold">
                                <i class="fas fa-check-circle me-1"></i> Approve Report
                            </button>
                        </form>
                        <button type="button" class="btn btn-outline-danger flex-grow-1 fw-semibold" data-toggle-reject="{{ $report->id }}">
                            <i class="fas fa-times-circle me-1"></i> Reject Report
                        </button>
                    </div>

                    <div id="reject-form-{{ $report->id }}" class="mt-3 p-3 rounded-3 alert-danger-surface" style="display:none;background:#fee2e2;border:1px solid #fecaca;">
                        <form action="{{ route('reports.reject', $report) }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="rejectReason{{ $report->id }}">
                                    Rejection Reason <span class="text-danger">*</span>
                                </label>
                                <textarea id="rejectReason{{ $report->id }}" name="rejection_reason" rows="3" class="form-control" placeholder="Explain why this report is being rejected..." required></textarea>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-danger flex-grow-1"><i class="fas fa-check me-1"></i> Send Rejection</button>
                                <button type="button" class="btn btn-outline-modern flex-grow-1" data-toggle-reject="{{ $report->id }}">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4">{{ $pendingReports->links() }}</div>
@else
    <div class="card-modern surface-card p-5 text-center">
        <div class="text-muted mb-3" style="font-size:3.25rem;opacity:0.4;"><i class="fas fa-check-double"></i></div>
        <h3 class="h5 fw-bold mb-2" style="font-family:'Space Grotesk Variable',sans-serif;">All Reports Reviewed!</h3>
        <p class="text-muted mx-auto mb-4" style="max-width:440px;">There are no pending reports waiting for approval. All submissions have been processed.</p>
        <a href="{{ route('admin.approvals') }}" class="btn btn-primary-modern">
            <i class="fas fa-arrow-left"></i> Back to Approvals
        </a>
    </div>
@endif
@endsection

@push('scripts')
<script nonce="@cspNonce">
document.querySelectorAll('[data-toggle-reject]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const form = document.getElementById('reject-form-' + this.getAttribute('data-toggle-reject'));
        if (!form) return;
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
    });
});
</script>
@endpush
