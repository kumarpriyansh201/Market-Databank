@extends('layouts.app')
@section('title', 'Manage Users')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1><i class="fas fa-users me-2 text-primary"></i> Manage Users</h1>
        <p>View and manage all registered users, roles, and account status.</p>
    </div>
</div>

{{-- Filter --}}
<div class="card-modern mb-4">
    <div class="card-body-modern">
        <form method="GET" class="row g-2 align-items-end form-modern">
            <div class="col-12 col-md-5 col-lg-4">
                <label class="form-label" for="userSearch">Search</label>
                <input id="userSearch" type="text" name="search" class="form-control form-control-sm" placeholder="Search name or email..." value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label" for="userRole">Role</label>
                <select id="userRole" name="role" class="form-select form-select-sm">
                    <option value="">All Roles</option>
                    <option value="admin" {{ request('role')=='admin'?'selected':'' }}>Admin</option>
                    <option value="contributor" {{ request('role')=='contributor'?'selected':'' }}>Contributor</option>
                    <option value="user" {{ request('role')=='user'?'selected':'' }}>User</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary-modern btn-sm flex-grow-1"><i class="fas fa-search"></i> Filter</button>
                <a href="{{ route('admin.users') }}" class="btn btn-outline-modern btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

{{-- Users Table --}}
<div class="card-modern">
    <div class="card-body-modern">
        <div class="table-responsive">
            <table class="table-modern admin-users-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($u->avatar)
                                        <img src="{{ asset('storage/' . $u->avatar) }}" alt="{{ $u->name }}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;display:block;">
                                    @else
                                        <div style="width:36px;height:36px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;">
                                            {{ strtoupper(substr($u->name,0,1)) }}
                                        </div>
                                    @endif
                                    {{ $u->name }}
                                </div>
                            </td>
                            <td>{{ $u->email }}</td>
                            <td><span class="badge-modern badge-{{ $u->isAdmin() ? 'primary' : 'info' }}">{{ $u->roleLabel() }}</span></td>
                            <td>
                                @if($u->is_active)
                                    <span class="badge-modern badge-success">Active</span>
                                @else
                                    <span class="badge-modern badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>{{ $u->created_at->format('M d, Y') }}</td>
                            <td class="text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-sm btn-outline-modern" aria-label="Edit user {{ $u->name }}" title="Edit user"><i class="fas fa-edit"></i></a>
                                    @if($u->id !== auth()->id())
                                        <form method="POST" action="{{ route('admin.users.delete', $u) }}" class="d-inline" data-confirm="Delete this user?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-modern text-danger" aria-label="Delete user {{ $u->name }}" title="Delete user"><i class="fas fa-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-4">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $users->links() }}</div>
    </div>
</div>
@endsection
