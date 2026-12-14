@extends('layouts.app')
@section('title', 'Upload Report - Market Databank')

@section('content')
<div class="surface-hero-banner surface-hero-teal mb-4">
    <div class="d-flex align-items-center gap-3">
        <i class="fas fa-file-upload fa-2x"></i>
        <div>
            <h1 class="h4 fw-bold mb-1" style="font-family:'Space Grotesk Variable',sans-serif;">Upload Report</h1>
            <p class="mb-0 small opacity-75">Share structured insights using PDF, Excel, CSV, Word, or image attachments.</p>
        </div>
    </div>
</div>

<div class="card-modern surface-card">
    <div class="card-body-modern">
        <form action="{{ route('reports.upload.store') }}" method="POST" enctype="multipart/form-data" class="form-modern d-grid gap-4">
            @csrf

            <div>
                <label for="title" class="form-label"><span class="text-danger">*</span> Report Title</label>
                <input type="text" id="title" name="title" value="{{ old('title') }}" placeholder="e.g., Q1 Market Analysis Report" class="form-control" required>
                @error('title') <small class="text-danger">{{ $message }}</small> @enderror
            </div>

            <div>
                <label for="description" class="form-label">Description <span class="text-muted small">(Optional)</span></label>
                <textarea id="description" name="description" rows="4" placeholder="Describe the report content, key findings, or notes..." class="form-control">{{ old('description') }}</textarea>
                @error('description') <small class="text-danger">{{ $message }}</small> @enderror
            </div>

            <div>
                <label for="file" class="form-label"><span class="text-danger">*</span> Upload File</label>
                <div id="dropZone" class="surface-banner-teal text-center p-4" style="cursor:pointer;">
                    <input type="file" id="file" name="file" accept=".pdf,.xlsx,.xls,.csv,.docx,.jpg,.jpeg,.png" class="d-none" required>
                    <i class="fas fa-cloud-upload-alt fa-2x text-primary mb-2"></i>
                    <p class="mb-1 fw-semibold">Click to choose a file <span class="fw-normal text-muted">or drag and drop</span></p>
                    <p class="mb-0 small text-muted">PDF, Excel, CSV, Word, JPG, PNG &bull; Max 20 MB</p>
                    <p id="fileName" class="mt-2 mb-0 small text-success fw-semibold" style="display:none;">
                        <i class="fas fa-check-circle me-1"></i><span id="fileNameText"></span>
                    </p>
                </div>
                @error('file') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
            </div>

            <div class="row g-2 small">
                <div class="col-6 col-md-4 col-lg-2"><div class="p-2 rounded border surface-subtle text-center"><i class="fas fa-file-pdf text-primary me-1"></i>PDF</div></div>
                <div class="col-6 col-md-4 col-lg-2"><div class="p-2 rounded border surface-subtle text-center"><i class="fas fa-file-excel text-success me-1"></i>XLSX</div></div>
                <div class="col-6 col-md-4 col-lg-2"><div class="p-2 rounded border surface-subtle text-center"><i class="fas fa-file-csv text-warning me-1"></i>CSV</div></div>
                <div class="col-6 col-md-4 col-lg-2"><div class="p-2 rounded border surface-subtle text-center"><i class="fas fa-file-word text-info me-1"></i>DOCX</div></div>
                <div class="col-12 col-md-8 col-lg-4"><div class="p-2 rounded border surface-subtle text-center"><i class="fas fa-file-image text-danger me-1"></i>JPG / PNG Images</div></div>
            </div>

            @if(!auth()->user()->isAdmin())
                <div class="alert alert-warning mb-0 small">
                    <i class="fas fa-info-circle me-1"></i>
                    <strong>Heads up!</strong> Your uploaded report will be reviewed by an administrator before public approval. Track its status in My Uploads.
                </div>
            @endif

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <button type="submit" class="btn btn-primary-modern flex-grow-1">
                    <i class="fas fa-cloud-arrow-up"></i> Upload Report
                </button>
                <a href="{{ route('reports.myUploads') }}" class="btn btn-outline-modern flex-grow-1">
                    <i class="fas fa-arrow-left"></i> My Uploads
                </a>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="@cspNonce">
document.addEventListener('DOMContentLoaded', function() {
    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('file');
    const fileName = document.getElementById('fileName');
    const fileNameText = document.getElementById('fileNameText');
    if (!dropZone || !fileInput) return;

    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(ev => {
        dropZone.addEventListener(ev, e => { e.preventDefault(); e.stopPropagation(); }, false);
    });

    dropZone.addEventListener('drop', e => {
        if (e.dataTransfer?.files?.length) {
            fileInput.files = e.dataTransfer.files;
            updateFileName();
        }
    });

    fileInput.addEventListener('change', updateFileName);
    dropZone.addEventListener('click', () => fileInput.click());

    function updateFileName() {
        if (fileInput.files && fileInput.files[0]) {
            fileNameText.textContent = fileInput.files[0].name;
            fileName.style.display = 'block';
        } else {
            fileName.style.display = 'none';
        }
    }
});
</script>
@endpush
