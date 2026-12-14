<div class="mt-3 pt-2 border-top d-grid gap-3">
    @if(!empty($payload['quote_cards']))
        <div class="row g-2">
            @foreach($payload['quote_cards'] as $card)
                <div class="col-md-4 col-sm-6">
                    <a href="{{ $card['url'] }}" class="d-block p-2 rounded border surface-card text-decoration-none">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="small">{{ $card['symbol'] }}</strong>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size:0.65rem;">{{ $card['freshness_label'] }}</span>
                        </div>
                        <div class="fw-bold mt-1">
                            {{ $card['price'] !== null ? ($card['currency'] . ' ' . number_format((float) $card['price'], 2)) : 'Unavailable' }}
                        </div>
                        <div class="text-muted" style="font-size:0.7rem;">{{ $card['source'] }}</div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($payload['comparison_table']))
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 small">
                <thead>
                    <tr>
                        @foreach($payload['comparison_table']['headers'] as $hdr)
                            <th>{{ $hdr }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($payload['comparison_table']['rows'] as $row)
                        <tr>
                            @foreach($row as $cell)
                                <td>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if(!empty($payload['chart']))
        @php($chartId = 'aiChart_' . $messageId . '_' . substr(md5($payload['chart']['title'] ?? ''), 0, 6))
        <div class="p-2 rounded border surface-card">
            <div class="d-flex justify-content-between small mb-2">
                <strong>{{ $payload['chart']['title'] }}</strong>
                <span class="text-muted">{{ $payload['chart']['source'] ?? '' }}</span>
            </div>
            <div style="position:relative;height:210px;">
                <canvas id="{{ $chartId }}"></canvas>
            </div>
        </div>
        @push('scripts')
        <script nonce="@cspNonce">
        document.addEventListener('DOMContentLoaded', function () {
            const el = document.getElementById('{{ $chartId }}');
            if (!el || typeof Chart === 'undefined') return;
            const cfg = @json($payload['chart']);
            const palette = ['#0d9488', '#f97316', '#3b82f6', '#a855f7'];
            new Chart(el, {
                type: 'line',
                data: {
                    labels: cfg.labels || [],
                    datasets: (cfg.datasets || []).map((ds, i) => ({
                        label: ds.label,
                        data: ds.data,
                        borderColor: palette[i % palette.length],
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        tension: 0.25,
                        pointRadius: 1.5,
                    }))
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        });
        </script>
        @endpush
    @endif

    @if(!empty($payload['statistics_summary']))
        @php($st = $payload['statistics_summary'])
        <div class="p-2 rounded border surface-card small">
            <div class="fw-bold mb-1"><i class="fas fa-calculator text-primary me-1"></i> {{ $st['scope'] }}</div>
            <div>Observations: <strong>{{ $st['observation_count'] }}</strong> · Missing: <strong>{{ $st['missing_values'] }}</strong> · Duplicates: <strong>{{ $st['duplicate_observations'] }}</strong></div>
            @if(!empty($st['price_stats']))
                <div>Min: <strong>{{ $st['price_stats']['min'] }}</strong> · Max: <strong>{{ $st['price_stats']['max'] }}</strong> · Mean: <strong>{{ $st['price_stats']['mean'] }}</strong> · Median: <strong>{{ $st['price_stats']['median'] }}</strong></div>
            @endif
        </div>
    @endif

    @if(!empty($payload['dataset_cards']))
        <div class="row g-2">
            @foreach($payload['dataset_cards'] as $dsCard)
                <div class="col-md-6">
                    <a href="{{ $dsCard['url'] }}" class="d-block p-2 rounded border surface-card text-decoration-none small">
                        <div class="fw-bold text-truncate">{{ $dsCard['title'] }}</div>
                        <div class="text-muted">{{ $dsCard['category'] }} · {{ $dsCard['source'] }} · {{ $dsCard['data_date'] }}</div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($payload['news_references']))
        <div class="p-2 rounded border surface-card small">
            <div class="fw-bold mb-1"><i class="fas fa-newspaper text-primary me-1"></i> Grounded News Sources</div>
            <ul class="mb-0 ps-3">
                @foreach($payload['news_references'] as $nRef)
                    <li>
                        <a href="{{ $nRef['url'] }}" target="_blank" rel="noopener noreferrer">{{ $nRef['title'] }}</a>
                        <span class="text-muted">({{ $nRef['publisher'] }})</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
