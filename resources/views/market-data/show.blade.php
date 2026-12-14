@extends('layouts.app')
@section('title', $marketData->display_title . ' - Market Data')

@section('content')
<div class="page-header">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb" style="font-size:0.85rem;">
            <li class="breadcrumb-item"><a href="{{ route('market-data.index') }}" style="color:var(--primary);text-decoration:none;">Market Data</a></li>
            <li class="breadcrumb-item active">{{ $marketData->display_title }}</li>
        </ol>
    </nav>
</div>

<div class="row g-4">
    <!-- Main Content -->
    <div class="col-lg-8">
        <div class="card-modern mb-4">
            <div class="card-header-modern flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3">
                    <x-category-thumbnail :category="$marketData->category->name ?? 'default'" size="44" />
                    <div>
                        <h5 class="mb-1">{{ $marketData->display_title }}</h5>
                        @if($marketData->title && $marketData->product)
                            <small class="text-muted">Product: {{ $marketData->product->name }} &middot; Category graphic is illustrative</small>
                        @else
                            <small class="text-muted">{{ $marketData->category->name ?? 'Dataset' }} &middot; Category graphic is illustrative</small>
                        @endif
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge-modern {{ $marketData->provenanceBadgeClass() }}" title="Dataset Provenance Classification">
                        {{ $marketData->provenanceLabel() }}
                    </span>
                    @if($marketData->status === 'approved')
                        <span class="badge-modern badge-success">Approved</span>
                    @elseif($marketData->status === 'draft')
                        <span class="badge-modern badge-info">Draft</span>
                    @elseif($marketData->status === 'pending')
                        <span class="badge-modern badge-warning">Pending</span>
                    @else
                        <span class="badge-modern badge-danger">Rejected</span>
                    @endif
                    <a href="{{ route('market-data.download', $marketData) }}" class="btn btn-outline-modern btn-sm">
                        <i class="fas fa-file-csv me-1"></i> CSV
                    </a>
                    <a href="{{ route('market-data.download', ['marketData' => $marketData, 'format' => 'xlsx']) }}" class="btn btn-outline-modern btn-sm">
                        <i class="fas fa-file-excel me-1"></i> XLSX
                    </a>
                    @if(auth()->user()->isUser() && $marketData->status === 'approved')
                        <form method="POST" action="{{ route('market-data.save', $marketData) }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn {{ $isSaved ? 'btn-primary-modern' : 'btn-outline-modern' }} btn-sm">
                                <i class="fas fa-bookmark me-1"></i> {{ $isSaved ? 'Saved' : 'Save' }}
                            </button>
                        </form>
                    @endif
                    @if(auth()->user()->isAdmin() || (auth()->user()->isContributor() && auth()->id() === $marketData->user_id))
                        @if(in_array($marketData->status, ['draft', 'rejected'], true))
                            <form method="POST" action="{{ route('market-data.submit', $marketData) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-primary-modern btn-sm"><i class="fas fa-paper-plane me-1"></i> Submit</button>
                            </form>
                        @endif
                        <a href="{{ route('market-data.edit', $marketData) }}" class="btn btn-outline-modern btn-sm"><i class="fas fa-edit me-1"></i> Edit</a>
                        <form method="POST" action="{{ route('market-data.destroy', $marketData) }}" class="d-inline" data-confirm="Delete this dataset?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-modern btn-sm text-danger"><i class="fas fa-trash me-1"></i> Delete</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="card-body-modern">
                @if($marketData->description)
                    <p class="mb-3" style="font-size:0.95rem;line-height:1.6;">{{ $marketData->description }}</p>
                @endif

                @if($marketData->tags->isNotEmpty())
                    <div class="d-flex gap-2 flex-wrap mb-3">
                        @foreach($marketData->tags as $tag)
                            <a href="{{ route('market-data.index', ['tag' => $tag->slug]) }}" class="badge-modern badge-info text-decoration-none">#{{ $tag->name }}</a>
                        @endforeach
                    </div>
                @endif

                <div class="row g-3">
                    <div class="col-md-4 text-center">
                        <div class="surface-subtle" style="background:linear-gradient(135deg,rgba(13,148,136,0.1),rgba(248,250,252,0.7));border:1px solid var(--gray-200);border-radius:12px;padding:1.25rem;min-width:0;">
                            <div style="font-size:0.75rem;color:var(--gray-500);text-transform:uppercase;letter-spacing:1px;">{{ $marketData->valueLabel() }}</div>
                            <div style="font-size:clamp(1.25rem, 2.2vw, 1.75rem);font-weight:800;color:var(--primary);overflow-wrap:anywhere;">{{ $marketData->formatMeasurement($marketData->price) }}</div>
                            <div style="font-size:0.8rem;color:var(--gray-500);">unit: {{ $marketData->resolvedUnit() ?? 'unspecified' }}</div>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="surface-subtle" style="background:linear-gradient(135deg,rgba(16,185,129,0.12),rgba(248,250,252,0.7));border:1px solid var(--gray-200);border-radius:12px;padding:1.25rem;min-width:0;">
                            <div style="font-size:0.75rem;color:var(--gray-500);text-transform:uppercase;letter-spacing:1px;">Min Value</div>
                            <div style="font-size:clamp(1.25rem, 2.2vw, 1.75rem);font-weight:800;color:var(--success);overflow-wrap:anywhere;">{{ $marketData->formatMeasurement($marketData->min_price) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="surface-subtle" style="background:linear-gradient(135deg,rgba(239,68,68,0.1),rgba(248,250,252,0.7));border:1px solid var(--gray-200);border-radius:12px;padding:1.25rem;min-width:0;">
                            <div style="font-size:0.75rem;color:var(--gray-500);text-transform:uppercase;letter-spacing:1px;">Max Value</div>
                            <div style="font-size:clamp(1.25rem, 2.2vw, 1.75rem);font-weight:800;color:var(--danger);overflow-wrap:anywhere;">{{ $marketData->formatMeasurement($marketData->max_price) }}</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mt-3">
                    <div class="col-md-6">
                        <div class="surface-subtle" style="background:var(--gray-50);border-radius:10px;padding:1rem;">
                            <div style="font-size:0.75rem;color:var(--gray-500);margin-bottom:0.5rem;">Demand Level</div>
                            <div class="d-flex gap-1">
                                @for($i = 1; $i <= 5; $i++)
                                    <div style="flex:1;height:8px;border-radius:4px;background:{{ $i <= $marketData->demand_level ? '#10b981' : '#e2e8f0' }};"></div>
                                @endfor
                            </div>
                            <div style="font-size:0.75rem;color:var(--gray-500);margin-top:0.25rem;">{{ $marketData->demand_level }}/5</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="surface-subtle" style="background:var(--gray-50);border-radius:10px;padding:1rem;">
                            <div style="font-size:0.75rem;color:var(--gray-500);margin-bottom:0.5rem;">Supply Level</div>
                            <div class="d-flex gap-1">
                                @for($i = 1; $i <= 5; $i++)
                                    <div style="flex:1;height:8px;border-radius:4px;background:{{ $i <= $marketData->supply_level ? '#0d9488' : '#e2e8f0' }};"></div>
                                @endfor
                            </div>
                            <div style="font-size:0.75rem;color:var(--gray-500);margin-top:0.25rem;">{{ $marketData->supply_level }}/5</div>
                        </div>
                    </div>
                </div>

                @if($marketData->notes)
                    <div class="mt-3 surface-subtle" style="background:var(--gray-50);border-radius:10px;padding:1rem;">
                        <div style="font-size:0.75rem;color:var(--gray-500);margin-bottom:0.5rem;">Notes</div>
                        <p style="margin:0;font-size:0.875rem;">{{ $marketData->notes }}</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- Paginated Dataset Preview -->
        <div class="card-modern mb-4">
            <div class="card-header-modern flex-wrap gap-2">
                <div>
                    <h5 class="mb-0"><i class="fas fa-table me-2"></i>Dataset Preview</h5>
                    <small class="text-muted">
                        {{ $marketData->importBatch ? 'Batch: ' . $marketData->importBatch->original_filename : 'Product Series: ' . ($marketData->product->name ?? '-') }}
                        &bull; Total Records: {{ $previewRows->total() }}
                        @if($marketData->source) &bull; Source: {{ $marketData->source }} @endif
                    </small>
                </div>
            </div>
            <div class="card-body-modern p-0">
                <div class="table-responsive">
                    <table class="table-modern">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Location</th>
                                <th>Value</th>
                                <th>Min / Max</th>
                                <th>Demand / Supply</th>
                                <th>Source</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($previewRows as $pRow)
                                <tr>
                                    <td class="text-nowrap">{{ optional($pRow->data_date)->format('Y-m-d') }}</td>
                                    <td>{{ $pRow->location->name ?? '-' }}</td>
                                    <td class="text-nowrap fw-semibold">{{ $pRow->formatMeasurement($pRow->price) }}</td>
                                    <td class="text-nowrap"><small class="text-muted">{{ $pRow->formatMeasurement($pRow->min_price) }} – {{ $pRow->formatMeasurement($pRow->max_price) }}</small></td>
                                    <td class="text-nowrap">{{ $pRow->demand_level }}/5 &bull; {{ $pRow->supply_level }}/5</td>
                                    <td><small>{{ $pRow->resolvedSourceLabel() }}</small></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($previewRows->hasPages())
                    <div class="p-3">{{ $previewRows->links('pagination::bootstrap-5') }}</div>
                @endif
            </div>
        </div>

        <!-- Price History Chart -->
        @if($priceHistory->count() > 1)
            <div class="card-modern mb-4">
                <div class="card-header-modern">
                    <h5><i class="fas fa-chart-line me-2"></i>Price History</h5>
                </div>
                <div class="card-body-modern">
                    <div class="chart-container">
                        <canvas id="priceHistoryChart"></canvas>
                    </div>
                </div>
            </div>
        @endif

        <!-- Ratings & Reviews -->
        <div class="card-modern mb-4">
            <div class="card-header-modern flex-wrap gap-2">
                <h5><i class="fas fa-star me-2 text-warning"></i>Ratings & Reviews ({{ $approvedReviews->count() }})</h5>
                @if($averageRating !== null)
                    <span class="badge-modern badge-warning">{{ number_format($averageRating, 1) }} / 5.0</span>
                @endif
            </div>
            <div class="card-body-modern">
                @if($marketData->status === 'approved')
                    @if(!$userReview)
                        <form method="POST" action="{{ route('reviews.store', $marketData) }}" class="mb-4 form-modern">
                            @csrf
                            <div class="row g-3 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label">Rating *</label>
                                    <select name="rating" class="form-select" required>
                                        <option value="">Select</option>
                                        @for($r = 5; $r >= 1; $r--)
                                            <option value="{{ $r }}">{{ $r }} Star{{ $r > 1 ? 's' : '' }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label">Review (optional)</label>
                                    <input type="text" name="review" class="form-control" placeholder="Share feedback on data accuracy or usefulness..." maxlength="1000">
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary-modern w-100">Submit</button>
                                </div>
                            </div>
                        </form>
                    @else
                        <div class="alert-info-surface mb-4" style="background:#eff6ff;border-radius:10px;padding:0.9rem 1rem;font-size:0.85rem;color:#1e40af;">
                            <i class="fas fa-check-circle me-1"></i> You rated this dataset <strong>{{ $userReview->rating }}/5</strong>. Use the controls below to update or delete your review.
                        </div>
                    @endif
                @endif

                @forelse($reviews as $rev)
                    <div class="mb-3 pb-3" style="border-bottom:1px solid var(--gray-200);">
                        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                            <div>
                                <strong>{{ $rev->user->name ?? 'User' }}</strong>
                                <span class="ms-2" style="color:#f59e0b;">
                                    @for($s = 1; $s <= 5; $s++)
                                        <i class="fas fa-star" style="opacity:{{ $s <= $rev->rating ? '1' : '0.25' }};"></i>
                                    @endfor
                                </span>
                                @if(!$rev->is_approved)
                                    <span class="badge-modern badge-danger ms-2">Hidden by Admin</span>
                                @endif
                                <small class="text-muted ms-2">{{ $rev->created_at->diffForHumans() }}</small>
                            </div>
                            <div class="d-flex gap-1">
                                @if(auth()->id() === $rev->user_id)
                                    <button type="button" class="btn btn-sm btn-outline-modern" data-bs-toggle="collapse" data-bs-target="#editReview{{ $rev->id }}">Edit</button>
                                @endif
                                @if(auth()->user()->isAdmin())
                                    <form method="POST" action="{{ route('reviews.moderate', $rev) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="is_approved" value="{{ $rev->is_approved ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-sm btn-outline-modern">{{ $rev->is_approved ? 'Hide' : 'Approve' }}</button>
                                    </form>
                                @endif
                                @if(auth()->id() === $rev->user_id || auth()->user()->isAdmin())
                                    <form method="POST" action="{{ route('reviews.destroy', $rev) }}" class="d-inline" data-confirm="Delete this review?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-modern text-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if($rev->review)
                            <p class="mt-1 mb-0" style="font-size:0.88rem;">{{ $rev->review }}</p>
                        @endif

                        @if(auth()->id() === $rev->user_id)
                            <div class="collapse mt-2" id="editReview{{ $rev->id }}">
                                <form method="POST" action="{{ route('reviews.update', $rev) }}" class="row g-2 form-modern">
                                    @csrf @method('PUT')
                                    <div class="col-md-3">
                                        <select name="rating" class="form-select form-select-sm" required>
                                            @for($r = 5; $r >= 1; $r--)
                                                <option value="{{ $r }}" {{ $rev->rating === $r ? 'selected' : '' }}>{{ $r }} Star{{ $r > 1 ? 's' : '' }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <input type="text" name="review" class="form-control form-control-sm" value="{{ $rev->review }}">
                                    </div>
                                    <div class="col-md-2">
                                        <button type="submit" class="btn btn-primary-modern btn-sm w-100">Save</button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-center text-muted mb-0" style="font-size:0.85rem;">No reviews yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Comments -->
        <div class="card-modern">
            <div class="card-header-modern">
                <h5><i class="fas fa-comments me-2"></i>Comments ({{ $marketData->comments->count() }})</h5>
            </div>
            <div class="card-body-modern">
                <form method="POST" action="{{ route('comments.store', $marketData) }}" class="mb-4 form-modern">
                    @csrf
                    <div class="d-flex gap-2">
                        <input type="text" name="body" class="form-control" placeholder="Add a comment..." required>
                        <button type="submit" class="btn btn-primary-modern">Post</button>
                    </div>
                </form>

                @forelse($marketData->comments as $comment)
                    <div class="d-flex gap-2 mb-3" style="padding-bottom:0.75rem;border-bottom:1px solid var(--gray-100);">
                        <div class="user-avatar" style="width:32px;height:32px;font-size:0.7rem;flex-shrink:0;">
                            @if($comment->user->avatar)
                                <img src="{{ asset('storage/' . $comment->user->avatar) }}" alt="{{ $comment->user->name }}">
                            @else
                                {{ strtoupper(substr($comment->user->name, 0, 1)) }}
                            @endif
                        </div>
                        <div class="flex-grow-1">
                            <div style="font-weight:600;font-size:0.85rem;">{{ $comment->user->name }} <span style="font-weight:400;color:var(--gray-500);font-size:0.75rem;">{{ $comment->created_at->diffForHumans() }}</span></div>
                            <p style="margin:0.25rem 0 0;font-size:0.85rem;">{{ $comment->body }}</p>
                        </div>
                        @if(auth()->id() === $comment->user_id || auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('comments.destroy', $comment) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm" style="color:var(--danger);background:none;border:none;"><i class="fas fa-trash-alt"></i></button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p style="text-align:center;color:var(--gray-500);font-size:0.85rem;">No comments yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
        <div class="card-modern mb-4">
            <div class="card-header-modern">
                <h5><i class="fas fa-info-circle me-2"></i>Dataset Metadata</h5>
            </div>
            <div class="card-body-modern">
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Category</div>
                    <div style="font-weight:500;">{{ $marketData->category->name ?? 'N/A' }}</div>
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Location</div>
                    <div style="font-weight:500;"><i class="fas fa-map-marker-alt me-1" style="color:var(--danger);"></i>{{ $marketData->location->name ?? 'N/A' }}</div>
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Data Date</div>
                    <div style="font-weight:500;">{{ $marketData->data_date->format('F d, Y') }}</div>
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Provenance</div>
                    <div style="font-weight:500;">{{ $marketData->provenanceLabel() }}</div>
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Source & Attribution</div>
                    <div style="font-weight:500;">{{ $marketData->resolvedSourceLabel() }}</div>
                    @if($marketData->source_url)
                        <a href="{{ $marketData->source_url }}" target="_blank" rel="noopener noreferrer" class="small text-break">{{ $marketData->source_url }}</a>
                    @endif
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Submitted By</div>
                    <div style="font-weight:500;">{{ $marketData->user->name ?? 'Unknown' }}</div>
                </div>
                <div class="mb-3">
                    <div style="font-size:0.75rem;color:var(--gray-500);">Created / Updated</div>
                    <div style="font-weight:500;">{{ $marketData->created_at->format('M d, Y') }} / {{ $marketData->updated_at->format('M d, Y') }}</div>
                </div>
                <div class="d-flex gap-3 pt-2 border-top">
                    <div>
                        <div style="font-size:0.72rem;color:var(--gray-500);">Views</div>
                        <div style="font-weight:700;">{{ $totalViews }}</div>
                    </div>
                    <div>
                        <div style="font-size:0.72rem;color:var(--gray-500);">Downloads</div>
                        <div style="font-weight:700;">{{ $totalDownloads }}</div>
                    </div>
                </div>
            </div>
        </div>

        @if($recentDownloads->isNotEmpty())
            <div class="card-modern mb-4">
                <div class="card-header-modern">
                    <h5><i class="fas fa-download me-2"></i>Recent Downloads</h5>
                </div>
                <div class="card-body-modern p-0">
                    @foreach($recentDownloads as $dl)
                        <div class="px-3 py-2 d-flex justify-content-between align-items-center" style="border-bottom:1px solid var(--gray-100);font-size:0.83rem;">
                            <span>{{ $dl->user->name ?? 'User' }}</span>
                            <small class="text-muted">{{ $dl->created_at->diffForHumans() }}</small>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($relatedData->count() > 0)
            <div class="card-modern">
                <div class="card-header-modern">
                    <h5><i class="fas fa-link me-2"></i>Related Data</h5>
                </div>
                <div class="card-body-modern p-0">
                    @foreach($relatedData as $related)
                        <a href="{{ route('market-data.show', $related) }}" class="d-flex align-items-center justify-content-between px-3 py-2 text-decoration-none" style="border-bottom:1px solid var(--gray-100);">
                            <div>
                                <div style="font-weight:500;font-size:0.85rem;color:var(--gray-900);">{{ $related->location->name ?? 'N/A' }}</div>
                                <div style="font-size:0.75rem;color:var(--gray-500);">{{ $related->data_date->format('M d, Y') }}</div>
                            </div>
                            <div style="font-weight:700;color:var(--primary);">{{ $related->formatMeasurement($related->price) }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
@if($priceHistory->count() > 1)
<script nonce="@cspNonce">
    new Chart(document.getElementById('priceHistoryChart'), {
        type: 'line',
        data: {
            labels: @json($priceHistory->pluck('data_date')->map(fn($d) => $d->format('M d'))),
            datasets: [{
                label: @json($marketData->valueLabel() . ($marketData->resolvedUnit() ? ' (' . $marketData->resolvedUnit() . ')' : '')),
                data: @json($priceHistory->pluck('price')),
                borderColor: '#0d9488',
                backgroundColor: 'rgba(13,148,136,0.12)',
                fill: true,
                tension: 0.4,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: false, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } }
            }
        }
    });
</script>
@endif
@endpush
