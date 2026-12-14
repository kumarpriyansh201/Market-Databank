@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1><i class="fas fa-bell me-2"></i> Notifications</h1>
        <p>Stay updated with your latest activity alerts.</p>
    </div>
    @if($notifications->where('is_read', false)->count())
        <form method="POST" action="{{ route('notifications.mark-all-read') }}">
            @csrf
            <button class="btn btn-outline-modern"><i class="fas fa-check-double me-1"></i> Mark All Read</button>
        </form>
    @endif
</div>

<div class="card-modern">
    <div class="card-body-modern p-0">
        @forelse($notifications as $n)
            <div class="d-flex align-items-start gap-3 p-3 notification-item {{ !$n->is_read ? 'unread' : '' }}" style="border-bottom: 1px solid var(--gray-200); transition: background 0.2s;">
                <div style="width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;
                    background: {{ $n->type == 'success' ? 'rgba(16,185,129,0.12)' : ($n->type == 'error' ? 'rgba(239,68,68,0.12)' : ($n->type == 'info' ? 'rgba(59,130,246,0.12)' : 'rgba(13,148,136,0.12)')) }};
                    color: {{ $n->type == 'success' ? '#10b981' : ($n->type == 'error' ? '#ef4444' : ($n->type == 'info' ? '#3b82f6' : '#0d9488')) }};">
                    <i class="fas {{ $n->type == 'success' ? 'fa-check-circle' : ($n->type == 'error' ? 'fa-times-circle' : ($n->type == 'info' ? 'fa-info-circle' : 'fa-bell')) }}"></i>
                </div>
                <div class="flex-grow-1 min-w-0">
                    @if($n->link)
                        <a href="{{ $n->link }}" class="text-decoration-none d-block">
                            <h6 class="mb-1 notification-title" style="font-weight:{{ $n->is_read ? '500' : '700' }}; color: var(--gray-900);">{{ $n->title }}</h6>
                            <p class="text-muted mb-1" style="font-size:0.9rem;">{{ $n->message }}</p>
                            <small class="text-muted">{{ $n->created_at->diffForHumans() }}</small>
                        </a>
                    @else
                        <h6 class="mb-1 notification-title" style="font-weight:{{ $n->is_read ? '500' : '700' }}; color: var(--gray-900);">{{ $n->title }}</h6>
                        <p class="text-muted mb-1" style="font-size:0.9rem;">{{ $n->message }}</p>
                        <small class="text-muted">{{ $n->created_at->diffForHumans() }}</small>
                    @endif
                </div>
                <div>
                    @if(!$n->is_read)
                        <form method="POST" action="{{ route('notifications.read', $n) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-modern" title="Mark as read"><i class="fas fa-check"></i></button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-5 text-muted">
                <i class="fas fa-bell-slash fa-3x mb-3"></i>
                <p>No notifications yet.</p>
            </div>
        @endforelse
        <div class="p-3">{{ $notifications->links() }}</div>
    </div>
</div>
@endsection
