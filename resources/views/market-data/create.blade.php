@extends('layouts.app')
@section('title', 'Submit Market Data')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <h1>Submit Market Data</h1>
        <p>Contribute structured market datasets with attribution, tags, and pricing insights.</p>
    </div>
    <a href="{{ route('market-data.import') }}" class="btn btn-outline-modern">
        <i class="fas fa-file-excel me-1"></i> Bulk CSV / XLSX Import
    </a>
</div>

<div class="card-modern">
    <div class="card-body-modern">
        <form method="POST" action="{{ route('market-data.store') }}" class="form-modern">
            @csrf
            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label">Dataset Title</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title') }}" placeholder="e.g. Q1 Maharashtra GDP Benchmark">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Tags (comma-separated)</label>
                    <input type="text" name="tags" class="form-control" value="{{ old('tags') }}" placeholder="e.g. macro, quarterly, india">
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Short summary of dataset scope and methodology...">{{ old('description') }}</textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Product *</label>
                    <select name="product_id" class="form-select" required id="productSelect">
                        <option value="">Select Product</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" data-category="{{ $product->category_id }}" {{ old('product_id') == $product->id ? 'selected' : '' }}>
                                {{ $product->name }} ({{ $product->unit }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Category *</label>
                    <select name="category_id" class="form-select" required id="categorySelect">
                        <option value="">Select Category</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Location *</label>
                    <select name="location_id" class="form-select" required>
                        <option value="">Select Location</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" {{ old('location_id') == $loc->id ? 'selected' : '' }}>{{ $loc->name }}, {{ $loc->state }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Data Date *</label>
                    <input type="date" name="data_date" class="form-control" value="{{ old('data_date', date('Y-m-d')) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price (₹) *</label>
                    <input type="number" name="price" class="form-control" step="0.01" min="0" value="{{ old('price') }}" required placeholder="e.g. 150.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Min Price (₹)</label>
                    <input type="number" name="min_price" class="form-control" step="0.01" min="0" value="{{ old('min_price') }}" placeholder="Optional">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Max Price (₹)</label>
                    <input type="number" name="max_price" class="form-control" step="0.01" min="0" value="{{ old('max_price') }}" placeholder="Optional">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Demand Level * (1-5)</label>
                    <select name="demand_level" class="form-select" required>
                        @for($i = 1; $i <= 5; $i++)
                            <option value="{{ $i }}" {{ old('demand_level', 3) == $i ? 'selected' : '' }}>{{ $i }} - {{ ['Very Low','Low','Medium','High','Very High'][$i-1] }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Supply Level * (1-5)</label>
                    <select name="supply_level" class="form-select" required>
                        @for($i = 1; $i <= 5; $i++)
                            <option value="{{ $i }}" {{ old('supply_level', 3) == $i ? 'selected' : '' }}>{{ $i }} - {{ ['Very Low','Low','Medium','High','Very High'][$i-1] }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Source / Attribution</label>
                    <input type="text" name="source" class="form-control" value="{{ old('source') }}" placeholder="e.g. Official Bureau, APMC, Survey">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Source URL</label>
                    <input type="url" name="source_url" class="form-control" value="{{ old('source_url') }}" placeholder="https://example.org/dataset">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3" placeholder="Additional observations or notes...">{{ old('notes') }}</textarea>
                </div>
                <div class="col-12">
                    <div class="alert-info-surface" style="background:#eff6ff;border-radius:10px;padding:1rem;font-size:0.85rem;color:#1e40af;">
                        <i class="fas fa-info-circle me-1"></i>
                        @if(auth()->user()->isAdmin())
                            Submissions by administrators are published immediately as approved market data (unless saved as draft).
                        @else
                            Save as a draft to refine later, or submit for admin approval. Approved datasets become discoverable across the platform.
                        @endif
                    </div>
                </div>
                <div class="col-12 d-flex gap-2 flex-wrap">
                    <button type="submit" name="action" value="submit" class="btn btn-primary-modern">
                        <i class="fas fa-paper-plane me-2"></i> {{ auth()->user()->isAdmin() ? 'Publish Dataset' : 'Submit for Review' }}
                    </button>
                    <button type="submit" name="action" value="draft" class="btn btn-outline-modern">
                        <i class="fas fa-save me-2"></i> Save as Draft
                    </button>
                    <a href="{{ route('market-data.index') }}" class="btn btn-outline-modern">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="@cspNonce">
    document.getElementById('productSelect')?.addEventListener('change', function() {
        const option = this.options[this.selectedIndex];
        const catId = option.dataset.category;
        if (catId) {
            document.getElementById('categorySelect').value = catId;
        }
    });
</script>
@endpush
