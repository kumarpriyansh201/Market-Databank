@extends('layouts.app')
@section('title', 'Manage Locations')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1><i class="fas fa-map-marker-alt me-2 text-primary"></i> Manage Locations</h1>
        <p>Add and manage market locations.</p>
    </div>
    <button type="button" class="btn btn-primary-modern" data-bs-toggle="modal" data-bs-target="#addLocationModal"><i class="fas fa-plus"></i> Add Location</button>
</div>

<div class="card-modern">
    <div class="card-body-modern">
        <div class="table-responsive">
            <table class="table-modern">
                <thead><tr><th>Name</th><th>State</th><th>Country</th><th>Data Entries</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse($locations as $loc)
                        <tr>
                            <td><strong>{{ $loc->name }}</strong></td>
                            <td>{{ $loc->state ?? '-' }}</td>
                            <td>{{ $loc->country }}</td>
                            <td>{{ $loc->market_data_count }}</td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-modern" data-bs-toggle="modal" data-bs-target="#editLocation-{{ $loc->id }}" aria-label="Edit location {{ $loc->name }}" title="Edit location"><i class="fas fa-edit"></i></button>
                                <form method="POST" action="{{ route('admin.locations.delete', $loc) }}" class="d-inline" data-confirm="Delete this location?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-modern text-danger" aria-label="Delete location {{ $loc->name }}" title="Delete location"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4">No locations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('modals')
@foreach($locations as $loc)
<div class="modal fade" id="editLocation-{{ $loc->id }}" tabindex="-1" aria-labelledby="editLocationLabel-{{ $loc->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.locations.update', $loc) }}">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title" id="editLocationLabel-{{ $loc->id }}">Edit Location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label" for="locationName-{{ $loc->id }}">City / Market Name *</label><input id="locationName-{{ $loc->id }}" type="text" name="name" class="form-control" value="{{ $loc->name }}" maxlength="255" required></div>
                    <div class="mb-3"><label class="form-label" for="locationState-{{ $loc->id }}">State</label><input id="locationState-{{ $loc->id }}" type="text" name="state" class="form-control" value="{{ $loc->state }}" maxlength="255"></div>
                    <div class="mb-3"><label class="form-label" for="locationCountry-{{ $loc->id }}">Country</label><input id="locationCountry-{{ $loc->id }}" type="text" name="country" class="form-control" value="{{ $loc->country }}" maxlength="255"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-modern" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary-modern">Save Changes</button></div>
            </form>
        </div>
    </div>
</div>
@endforeach
<div class="modal fade" id="addLocationModal" tabindex="-1" aria-labelledby="addLocationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.locations.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="addLocationModalLabel">Add Location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label" for="newLocationName">City / Market Name *</label><input id="newLocationName" type="text" name="name" class="form-control" maxlength="255" required></div>
                    <div class="mb-3"><label class="form-label" for="newLocationState">State</label><input id="newLocationState" type="text" name="state" class="form-control" maxlength="255"></div>
                    <div class="mb-3"><label class="form-label" for="newLocationCountry">Country</label><input id="newLocationCountry" type="text" name="country" class="form-control" value="India" maxlength="255"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-modern" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary-modern">Create</button></div>
            </form>
        </div>
    </div>
</div>
@endpush
