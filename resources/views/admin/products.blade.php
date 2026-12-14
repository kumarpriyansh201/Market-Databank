@extends('layouts.app')
@section('title', 'Manage Products')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1><i class="fas fa-boxes-stacked me-2 text-primary"></i> Manage Products</h1>
        <p>Create and manage trackable products.</p>
    </div>
    <button type="button" class="btn btn-primary-modern" data-bs-toggle="modal" data-bs-target="#addProductModal"><i class="fas fa-plus"></i> Add Product</button>
</div>

{{-- Filters --}}
<div class="card-modern mb-4">
    <div class="card-body-modern">
        <form method="GET" class="row g-2 align-items-end form-modern">
            <div class="col-12 col-md-5 col-lg-4">
                <label class="form-label" for="prodSearch">Search</label>
                <input id="prodSearch" type="text" name="search" class="form-control form-control-sm" placeholder="Search product..." value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-3 col-lg-3">
                <label class="form-label" for="prodCat">Category</label>
                <select id="prodCat" name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary-modern btn-sm flex-grow-1"><i class="fas fa-search"></i> Filter</button>
                <a href="{{ route('admin.products') }}" class="btn btn-outline-modern btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card-modern">
    <div class="card-body-modern">
        <div class="table-responsive">
            <table class="table-modern">
                <thead><tr><th>Product</th><th>Category</th><th>Unit</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse($products as $p)
                        <tr>
                            <td><strong>{{ $p->name }}</strong></td>
                            <td>{{ $p->category->name ?? '-' }}</td>
                            <td>{{ $p->unit }}</td>
                            <td>
                                @if($p->is_active)
                                    <span class="badge-modern badge-success">Active</span>
                                @else
                                    <span class="badge-modern badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-modern me-1" data-bs-toggle="modal" data-bs-target="#editProd{{ $p->id }}" aria-label="Edit product"><i class="fas fa-edit"></i></button>
                                <form method="POST" action="{{ route('admin.products.delete', $p) }}" class="d-inline" data-confirm="Delete this product?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-modern text-danger" aria-label="Delete product"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4">No products found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $products->links() }}</div>
    </div>
</div>
@endsection

@push('modals')
@foreach($products as $p)
    <div class="modal fade" id="editProd{{ $p->id }}" tabindex="-1" aria-labelledby="editProdLabel{{ $p->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('admin.products.update', $p) }}">
                    @csrf @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title" id="editProdLabel{{ $p->id }}">Edit Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" value="{{ $p->name }}" required></div>
                        <div class="mb-3">
                            <label class="form-label">Category *</label>
                            <select name="category_id" class="form-select" required>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ $p->category_id == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3"><label class="form-label">Unit *</label><input type="text" name="unit" class="form-control" value="{{ $p->unit }}" required></div>
                        <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2">{{ $p->description }}</textarea></div>
                        <div class="form-check"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="prodActive{{ $p->id }}" {{ $p->is_active ? 'checked' : '' }}><label class="form-check-label" for="prodActive{{ $p->id }}">Active</label></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-modern" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary-modern">Save</button></div>
                </form>
            </div>
        </div>
    </div>
@endforeach

<div class="modal fade" id="addProductModal" tabindex="-1" aria-labelledby="addProductModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.products.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="addProductModalLabel">Add Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" required></div>
                    <div class="mb-3">
                        <label class="form-label">Category *</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">Select Category</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3"><label class="form-label">Unit *</label><input type="text" name="unit" class="form-control" value="kg" required></div>
                    <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-modern" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary-modern">Create</button></div>
            </form>
        </div>
    </div>
</div>
@endpush
