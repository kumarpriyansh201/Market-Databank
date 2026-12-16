@extends('layouts.app')
@section('title', 'Market AI Assistant - Market Databank')

@push('styles')
<style nonce="@cspNonce">
    .ai-chat-scroll {
        max-height: 540px;
        overflow-y: auto;
        padding: 1rem;
    }
    .ai-bubble {
        border-radius: 14px;
        padding: 0.9rem 1.05rem;
        max-width: 92%;
        word-break: break-word;
    }
    .ai-bubble-user {
        background: linear-gradient(135deg, #0d9488, #0f766e);
        color: #ffffff;
        margin-left: auto;
    }
    .ai-bubble-assistant {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #1e293b;
        margin-right: auto;
    }
    [data-theme="dark"] .ai-bubble-assistant {
        background: #0f172a;
        border-color: #334155;
        color: #f1f5f9;
    }
    .ai-markdown p:last-child { margin-bottom: 0; }
    .ai-markdown table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 0.75rem;
        font-size: 0.84rem;
        display: block;
        overflow-x: auto;
    }
    .ai-markdown th, .ai-markdown td {
        border: 1px solid #cbd5e1;
        padding: 0.35rem 0.6rem;
    }
    [data-theme="dark"] .ai-markdown th,
    [data-theme="dark"] .ai-markdown td {
        border-color: #334155;
    }
    .ai-conv-list {
        max-height: 290px;
        overflow-y: auto;
    }
    .ai-markdown pre {
        background: #0f172a;
        color: #e2e8f0;
        padding: 0.75rem;
        border-radius: 8px;
        overflow-x: auto;
        font-size: 0.82rem;
    }
    .ai-markdown code {
        font-size: 0.85em;
        padding: 0.1rem 0.3rem;
        border-radius: 4px;
        background: rgba(15, 23, 42, 0.08);
    }
    [data-theme="dark"] .ai-markdown code {
        background: rgba(255, 255, 255, 0.12);
    }
    .ai-conv-item.active {
        background: rgba(13, 148, 136, 0.12) !important;
        border-left: 3px solid #0d9488 !important;
    }
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div class="page-header mb-0">
        <h1><i class="fas fa-robot text-primary me-2"></i>Market AI Research Assistant</h1>
        <p class="text-muted mb-0">
            English, Hindi (हिन्दी), and Hinglish research assistance using only the provider and data sources enabled by the server operator.
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">
            <i class="fas fa-broadcast-tower me-1"></i> Live Markets
        </a>
        <a href="{{ route('news.index') }}" class="btn-outline-modern btn-sm">
            <i class="fas fa-newspaper me-1"></i> Market News
        </a>
        <form method="POST" action="{{ route('ai.conversations.store') }}" class="d-inline">
            @csrf
            <button type="submit" class="btn-primary-modern btn-sm">
                <i class="fas fa-plus me-1"></i> New Conversation
            </button>
        </form>
    </div>
</div>

@if(!$availability['available'])
    <div class="alert alert-warning surface-card border-warning mb-4" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="fas fa-exclamation-triangle mt-1"></i>
            <div>
                <strong>AI Language Model Unavailable:</strong> {{ $availability['reason'] }}
                <div class="small mt-1">
                    No simulated AI output will be shown. AI availability is controlled by deployment configuration; a local <code>.env</code> file or administrator toggle cannot override a hosted-demo restriction. You can still run deterministic Dataset Analysis below.
                </div>
            </div>
        </div>
    </div>
@endif

@if(config('hosted_demo.enabled') && config('ai.enabled') && !$hasAIPrivacyConsent)
    <div class="alert alert-warning surface-card border-warning mb-4" role="alert">
        <h2 class="h6">Before using hosted Gemini</h2>
        <p class="small mb-2">This project is currently configured for Gemini's {{ config('ai.hosted_data_tier', 'unpaid') }} service. Unpaid prompts and responses may be used to improve Google products and may be reviewed by people. Do not submit sensitive, confidential, personal, account, or credential information. Hosted AI tools do not expose private contributor datasets or import batches. Gemini's API terms require users to be 18+ and prohibit services directed to or likely to be accessed by under-18s. Review the <a href="{{ route('privacy') }}">Privacy Notice</a> and <a href="https://aistudio.google.com/docs/terms" target="_blank" rel="noopener noreferrer">Gemini terms</a>.</p>
        <form method="POST" action="{{ route('ai.consent.store') }}" class="d-grid gap-2">
            @csrf
            <label><input type="checkbox" name="accept_external_processing" value="1" required> I understand and consent to sending my prompt and permitted public market context to the configured AI provider.</label>
            <label><input type="checkbox" name="confirm_age_18" value="1" required> I affirm that I am at least 18 years old.</label>
            <button class="btn-primary-modern btn-sm" type="submit">Save consent</button>
        </form>
    </div>
@elseif(config('hosted_demo.enabled') && config('ai.enabled') && $hasAIPrivacyConsent)
    <div class="alert alert-light border small mb-4">AI external-processing consent is active. Never submit personal or confidential information. <form method="POST" action="{{ route('ai.consent.destroy') }}" class="d-inline">@csrf @method('DELETE')<button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Revoke consent</button></form></div>
@endif

<div class="row g-4">
    <!-- Conversation Sidebar -->
    <div class="col-lg-3">
        <div class="card-modern surface-card mb-4">
            <div class="card-header-custom">
                <h6 class="mb-0"><i class="fas fa-comments text-primary me-2"></i>Conversations</h6>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $conversations->count() }}</span>
            </div>
            <div class="list-group list-group-flush ai-conv-list">
                @foreach($conversations as $conv)
                    <div class="list-group-item surface-card ai-conv-item {{ $conv->id === $activeConversation->id ? 'active' : '' }} px-3 py-2">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <a href="{{ route('ai.conversations.show', $conv) }}" class="text-decoration-none flex-grow-1 small fw-semibold text-truncate" title="{{ $conv->title }}">
                                {{ $conv->title }}
                            </a>
                            <form method="POST" action="{{ route('ai.conversations.destroy', $conv) }}" data-confirm="Delete this conversation?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-link btn-sm text-danger p-0" aria-label="Delete conversation" title="Delete">
                                    <i class="fas fa-trash-alt" style="font-size:0.75rem;"></i>
                                </button>
                            </form>
                        </div>
                        <div class="text-muted" style="font-size:0.72rem;">
                            {{ $conv->message_count }} msg(s) · {{ ($conv->last_message_at ?? $conv->updated_at)?->diffForHumans() }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Deterministic Dataset Analysis Tool -->
        <div class="card-modern surface-card">
            <div class="card-header-custom">
                <h6 class="mb-0"><i class="fas fa-calculator text-primary me-2"></i>Dataset Analyzer</h6>
            </div>
            <div class="card-body-custom">
                <p class="small text-muted mb-2">Run exact backend statistics on datasets you are authorized to access.</p>
                <form id="deterministicAnalyzerForm" class="d-grid gap-2">
                    @csrf
                    <div>
                        <label class="form-label small fw-semibold mb-1">Authorized Market Dataset</label>
                        <select id="analyzerDatasetId" name="dataset_id" class="form-select form-select-sm">
                            <option value="">All authorized records (summary)</option>
                            @foreach($authorizedDatasets as $ds)
                                <option value="{{ $ds->id }}">#{{ $ds->id }} — {{ \Illuminate\Support\Str::limit($ds->display_title, 36) }} ({{ $ds->status }})</option>
                            @endforeach
                        </select>
                    </div>
                    @if($importBatches->isNotEmpty())
                        <div>
                            <label class="form-label small fw-semibold mb-1">Or Uploaded CSV/XLSX Batch</label>
                            <select id="analyzerBatchId" name="import_batch_id" class="form-select form-select-sm">
                                <option value="">None (use dataset above)</option>
                                @foreach($importBatches as $batch)
                                    <option value="{{ $batch->id }}">#{{ $batch->id }} — {{ \Illuminate\Support\Str::limit($batch->original_filename, 30) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button type="submit" class="btn-outline-modern btn-sm">
                        <i class="fas fa-chart-bar me-1"></i> Run Exact Analysis
                    </button>
                </form>
                <div id="analyzerResultBox" class="mt-3 d-none small p-2 rounded border surface-subtle"></div>
            </div>
        </div>
    </div>

    <!-- Main Chat Area -->
    <div class="col-lg-9">
        <div class="card-modern surface-card mb-3">
            <div class="card-header-custom flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h6 class="mb-0" id="activeConversationTitle">{{ $activeConversation->title }}</h6>
                    <span class="badge-modern badge-primary">{{ strtoupper($availability['provider']->providerKey()) }}</span>
                    <button type="button" class="btn btn-sm btn-outline-modern py-0 px-2" data-bs-toggle="modal" data-bs-target="#renameConversationModal" title="Rename conversation">
                        <i class="fas fa-pen" style="font-size:0.72rem;"></i> Rename
                    </button>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    @if($activeConversation->messages->where('role', 'user')->isNotEmpty())
                        <form method="POST" action="{{ route('ai.messages.regenerate', $activeConversation) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-modern" {{ (!$availability['available'] || (config('hosted_demo.enabled') && config('ai.enabled') && !$hasAIPrivacyConsent)) ? 'disabled' : '' }}>
                                <i class="fas fa-redo me-1"></i> Regenerate
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <!-- Messages List -->
            <div id="chatMessagesContainer" class="ai-chat-scroll">
                @forelse($activeConversation->messages as $msg)
                    @if($msg->role === 'user')
                        <div class="mb-3 d-flex flex-column align-items-end">
                            <div class="ai-bubble ai-bubble-user">
                                <div class="small fw-semibold mb-1 opacity-75">You · {{ $msg->created_at?->diffForHumans() }}</div>
                                <div>{{ $msg->content }}</div>
                            </div>
                        </div>
                    @else
                        <div class="mb-4 d-flex flex-column align-items-start">
                            <div class="ai-bubble ai-bubble-assistant w-100">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                    <span class="small fw-bold text-primary">
                                        <i class="fas fa-robot me-1"></i> Market Assistant
                                        @if($msg->model_name)
                                            <span class="text-muted fw-normal">({{ $msg->model_name }})</span>
                                        @endif
                                    </span>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="small text-muted">{{ $msg->created_at?->diffForHumans() }}</span>
                                        <button type="button" class="btn btn-sm btn-outline-modern py-0 px-2 copy-response-btn"
                                                data-raw="{{ $msg->content }}">
                                            <i class="fas fa-copy me-1"></i> Copy
                                        </button>
                                    </div>
                                </div>

                                <div class="ai-markdown">{!! \App\Services\Ai\SafeMarkdownRenderer::toSafeHtml($msg->content) !!}</div>

                                @if(!empty($msg->structured_payload))
                                    @include('ai.partials._structured_blocks', ['payload' => $msg->structured_payload, 'messageId' => $msg->id])
                                @endif

                                @if(!empty($msg->tool_trace))
                                    <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1 align-items-center">
                                        <span class="text-muted" style="font-size:0.72rem;">Verified tools:</span>
                                        @foreach($msg->tool_trace as $trace)
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size:0.68rem;">
                                                {{ $trace['tool'] ?? 'tool' }} ({{ $trace['status'] ?? 'ok' }})
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                @empty
                    <div id="emptyChatState" class="text-center py-4 px-3 text-muted">
                        <img src="{{ asset('images/market-databank/illustrations/ai-assistant-welcome.svg') }}"
                             alt="Market AI Research Assistant connected to market quotes, news, and datasets"
                             width="220"
                             height="140"
                             decoding="async"
                             class="mb-3 rounded-4 shadow-sm"
                             style="max-width:100%;height:auto;">
                        <p class="mb-1 fw-semibold" style="color:var(--gray-900);">Ask about live market quotes, Indian mandis, news, or your authorized datasets.</p>
                        <p class="small mb-0">Select a suggested prompt below or type naturally in English, Hindi (हिन्दी), or Hinglish.</p>
                    </div>
                @endforelse
            </div>

            <!-- Suggested Questions -->
            <div class="px-3 pt-2 pb-2 border-top surface-subtle">
                <div class="small text-muted fw-semibold mb-2"><i class="fas fa-sparkles text-primary me-1"></i>Suggested Prompts (English / हिन्दी / Hinglish):</div>
                <div class="d-flex flex-wrap gap-2 mb-1">
                    @foreach($suggestedQuestions as $sq)
                        <button type="button" class="btn btn-sm btn-outline-modern suggested-prompt-btn" style="font-size:0.78rem;padding:0.32rem 0.72rem;border-radius:999px;"
                                data-prompt="{{ $sq }}">
                            <i class="fas fa-comment-dots text-primary" style="font-size:0.72rem;"></i> {{ \Illuminate\Support\Str::limit($sq, 62) }}
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Message Composer -->
            <div class="card-body-custom border-top">
                <div id="chatErrorBanner" class="alert alert-danger d-none small mb-2"></div>
                <form id="aiChatForm" method="POST" action="{{ route('ai.messages.store', $activeConversation) }}">
                    @csrf
                    <div class="mb-2">
                        <textarea id="aiMessageInput" name="message" rows="2" maxlength="{{ $maxInputLength }}"
                                  class="form-control" required
                                  placeholder="Ask about Bitcoin, Gold, USD-INR, market news, or dataset statistics (max {{ $maxInputLength }} chars)..."></textarea>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="small text-muted">
                            <span id="charCounter">0</span>/{{ $maxInputLength }} chars · Informational research only, not investment advice.
                        </span>
                        <button id="aiSendButton" type="submit" class="btn-primary-modern btn-sm" {{ (!$availability['available'] || (config('hosted_demo.enabled') && config('ai.enabled') && !$hasAIPrivacyConsent)) ? 'disabled' : '' }}>
                            <span id="aiSendLabel"><i class="fas fa-paper-plane me-1"></i> Send Message</span>
                            <span id="aiSendSpinner" class="d-none"><span class="spinner-border spinner-border-sm me-1"></span> Grounding...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="alert alert-light surface-card small mb-0" style="border-left:3px solid #0d9488;">
            <i class="fas fa-shield-alt text-primary me-2"></i>
            <strong>Safety & Grounding Policy:</strong> If enabled, assistant outputs rely on authorized Market Databank tools and sources permitted for AI use. Disabled feeds remain unavailable, missing assets are not fabricated, and responses are informational—not personalized financial or trading advice.
        </div>
    </div>
</div>
@endsection

@push('modals')
<div class="modal fade" id="renameConversationModal" tabindex="-1" aria-labelledby="renameModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('ai.conversations.rename', $activeConversation) }}">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title" id="renameModalLabel">Rename Conversation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small fw-semibold">Conversation Title</label>
                    <input type="text" name="title" class="form-control" value="{{ $activeConversation->title }}" maxlength="150" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-modern btn-sm">Save Title</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endpush

@push('scripts')
<script nonce="@cspNonce">
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('aiMessageInput');
    const charCounter = document.getElementById('charCounter');
    const form = document.getElementById('aiChatForm');
    const sendBtn = document.getElementById('aiSendButton');
    const sendLabel = document.getElementById('aiSendLabel');
    const sendSpinner = document.getElementById('aiSendSpinner');
    const errBanner = document.getElementById('chatErrorBanner');
    const messagesBox = document.getElementById('chatMessagesContainer');

    if (messagesBox) {
        messagesBox.scrollTop = messagesBox.scrollHeight;
    }

    input?.addEventListener('input', () => {
        if (charCounter) charCounter.textContent = String(input.value.length);
    });

    document.querySelectorAll('.suggested-prompt-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            if (input) {
                input.value = btn.dataset.prompt || '';
                input.dispatchEvent(new Event('input'));
                input.focus();
            }
        });
    });

    document.querySelectorAll('.copy-response-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(btn.dataset.raw || '');
                btn.innerHTML = '<i class="fas fa-check me-1"></i> Copied';
                setTimeout(() => btn.innerHTML = '<i class="fas fa-copy me-1"></i> Copy', 1500);
            } catch (e) {}
        });
    });

    form?.addEventListener('submit', () => {
        errBanner?.classList.add('d-none');
        if (sendBtn && !sendBtn.disabled) {
            sendLabel?.classList.add('d-none');
            sendSpinner?.classList.remove('d-none');
            sendBtn.disabled = true;
        }
    });

    // Deterministic Dataset Analyzer Form
    const analyzerForm = document.getElementById('deterministicAnalyzerForm');
    const analyzerBox = document.getElementById('analyzerResultBox');
    analyzerForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!analyzerBox) return;
        analyzerBox.classList.remove('d-none');
        analyzerBox.textContent = 'Calculating verified statistics...';

        const datasetId = document.getElementById('analyzerDatasetId')?.value || '';
        const batchId = document.getElementById('analyzerBatchId')?.value || '';
        const token = analyzerForm.querySelector('input[name="_token"]')?.value || '';

        try {
            const res = await fetch('{{ route('ai.analyze-dataset') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    dataset_id: datasetId ? Number(datasetId) : null,
                    import_batch_id: batchId ? Number(batchId) : null,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.ok) {
                throw new Error(json.message || 'Analysis failed.');
            }
            const a = json.analysis || {};
            const ps = a.price_stats;
            const esc = (s) => {
                const d = document.createElement('div');
                d.textContent = String(s ?? '');
                return d.innerHTML;
            };
            analyzerBox.innerHTML = `
                <div class="fw-bold mb-1">${esc(a.scope)}</div>
                <div>Rows/Observations: <strong>${esc(a.observation_count)}</strong> · Columns: <strong>${esc(a.column_count ?? '—')}</strong></div>
                <div>Missing Values: <strong>${esc(a.missing_values)}</strong> · Duplicates: <strong>${esc(a.duplicate_observations)}</strong></div>
                ${ps ? `<div class="mt-1">Min: <strong>${esc(ps.min)}</strong> · Max: <strong>${esc(ps.max)}</strong><br>Mean: <strong>${esc(ps.mean)}</strong> · Median: <strong>${esc(ps.median)}</strong></div>` : ''}
                ${a.percentage_change !== null && a.percentage_change !== undefined ? `<div>Change: <strong>${esc(a.percentage_change)}%</strong> (${esc(a.trend)})</div>` : ''}
                ${a.date_range ? `<div class="text-muted mt-1">Range: ${esc(a.date_range.start)} to ${esc(a.date_range.end)}</div>` : ''}
            `;
        } catch (err) {
            analyzerBox.textContent = err.message || 'Unable to compute dataset statistics.';
        }
    });
});
</script>
@endpush
