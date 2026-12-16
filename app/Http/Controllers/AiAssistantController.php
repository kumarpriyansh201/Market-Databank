<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\ImportBatch;
use App\Models\MarketData;
use App\Services\Ai\AiProviderRegistry;
use App\Services\Ai\AiExternalProcessingConsent;
use App\Services\Ai\DatasetAnalysisService;
use App\Services\Ai\MarketAiOrchestratorService;
use App\Services\Ai\SafeMarkdownRenderer;
use Illuminate\Http\Request;

class AiAssistantController extends Controller
{
    public function __construct(
        private AiProviderRegistry $registry,
        private MarketAiOrchestratorService $orchestrator,
        private DatasetAnalysisService $datasetAnalysis,
        private AiExternalProcessingConsent $consent,
    ) {
    }

    public function index(Request $request)
    {
        return $this->renderWorkspace($request, null);
    }

    public function showConversation(Request $request, AiConversation $conversation)
    {
        $this->authorize('view', $conversation);

        return $this->renderWorkspace($request, $conversation);
    }

    public function storeConversation(Request $request)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'language' => 'nullable|in:auto,en,hi,hinglish',
        ]);

        $conversation = AiConversation::create([
            'user_id' => $request->user()->id,
            'title' => trim((string) ($validated['title'] ?? '')) ?: 'New Market Research Chat',
            'language' => $validated['language'] ?? 'auto',
            'provider_key' => $this->registry->resolveActiveKey(),
            'model_name' => $this->registry->resolveActive()->modelName(),
        ]);

        return redirect()->route('ai.conversations.show', $conversation);
    }

    public function renameConversation(Request $request, AiConversation $conversation)
    {
        $this->authorize('update', $conversation);

        $validated = $request->validate([
            'title' => 'required|string|min:2|max:150',
        ]);

        $conversation->update([
            'title' => trim($validated['title']),
        ]);

        return back()->with('success', 'Conversation renamed.');
    }

    public function destroyConversation(Request $request, AiConversation $conversation)
    {
        $this->authorize('delete', $conversation);
        $conversation->delete();

        return redirect()->route('ai.index')->with('success', 'Conversation deleted.');
    }

    public function sendMessage(Request $request, AiConversation $conversation)
    {
        $this->authorize('update', $conversation);

        $maxLen = max(100, (int) config('ai.max_input_length', 1500));
        $validated = $request->validate([
            'message' => "required|string|min:1|max:{$maxLen}",
        ]);

        $result = $this->orchestrator->handleUserMessage(
            $conversation,
            $request->user(),
            $validated['message'],
            persistUserMessage: true
        );

        if ($request->wantsJson()) {
            if (!$result['ok']) {
                return response()->json([
                    'ok' => false,
                    'error' => $result['error'],
                ], $result['status_code'] ?? 422);
            }

            $assistant = $result['assistant_message'];

            return response()->json([
                'ok' => true,
                'conversation_title' => $conversation->fresh()->title,
                'user_message' => [
                    'id' => $result['user_message']?->id,
                    'content' => $result['user_message']?->content,
                    'created_at' => $result['user_message']?->created_at?->diffForHumans(),
                ],
                'assistant_message' => [
                    'id' => $assistant->id,
                    'raw_markdown' => $assistant->content,
                    'html' => SafeMarkdownRenderer::toSafeHtml($assistant->content),
                    'structured_payload' => $assistant->structured_payload,
                    'tool_trace' => $assistant->tool_trace,
                    'provider_key' => $assistant->provider_key,
                    'model_name' => $assistant->model_name,
                    'created_at' => $assistant->created_at?->diffForHumans(),
                ],
            ]);
        }

        if (!$result['ok']) {
            return back()->with('error', $result['error']);
        }

        return redirect()->route('ai.conversations.show', $conversation);
    }

    public function regenerate(Request $request, AiConversation $conversation)
    {
        $this->authorize('update', $conversation);

        $lastUserMessage = $conversation->messages()
            ->where('role', 'user')
            ->latest('id')
            ->first();

        if (!$lastUserMessage) {
            return back()->with('error', 'No user prompt found in this conversation to regenerate.');
        }

        $availability = $this->registry->isAiGloballyAvailable($conversation->provider_key);
        if (!$availability['available']) {
            if ($request->wantsJson()) {
                return response()->json(['ok' => false, 'error' => $availability['reason']], 503);
            }

            return back()->with('error', $availability['reason']);
        }

        // Remove trailing assistant replies after the last user prompt cleanly before regenerating.
        $conversation->messages()
            ->where('id', '>', $lastUserMessage->id)
            ->where('role', 'assistant')
            ->delete();

        $result = $this->orchestrator->handleUserMessage(
            $conversation,
            $request->user(),
            $lastUserMessage->content,
            persistUserMessage: false
        );

        if (!$result['ok']) {
            return back()->with('error', $result['error']);
        }

        return redirect()->route('ai.conversations.show', $conversation)
            ->with('success', 'Response regenerated.');
    }

    public function analyzeDataset(Request $request)
    {
        $validated = $request->validate([
            'dataset_id' => 'nullable|integer|exists:market_data,id',
            'import_batch_id' => 'nullable|integer|exists:import_batches,id',
            'search' => 'nullable|string|max:120',
        ]);

        $user = $request->user();

        if (!empty($validated['import_batch_id'])) {
            $batch = ImportBatch::query()->findOrFail((int) $validated['import_batch_id']);
            if ($batch->user_id !== $user->id && !$user->isAdmin()) {
                abort(403, 'Unauthorized to analyze this import batch.');
            }
            $stats = $this->datasetAnalysis->analyzeAuthorizedImportBatch($user, $batch->id);

            return response()->json(['ok' => true, 'analysis' => $stats]);
        }

        if (!empty($validated['dataset_id'])) {
            $dataset = MarketData::query()->findOrFail((int) $validated['dataset_id']);
            if (!$user->can('view', $dataset)) {
                abort(403, 'Unauthorized to analyze this dataset.');
            }
        }

        $stats = $this->datasetAnalysis->analyzeAuthorizedMarketData($user, array_filter([
            'dataset_id' => $validated['dataset_id'] ?? null,
            'search' => $validated['search'] ?? null,
        ]));

        return response()->json(['ok' => true, 'analysis' => $stats]);
    }

    private function renderWorkspace(Request $request, ?AiConversation $activeConversation)
    {
        $user = $request->user();
        $conversations = $user->aiConversations()
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        if ($activeConversation === null && $conversations->isNotEmpty()) {
            $activeConversation = $conversations->first();
        }

        if ($activeConversation === null) {
            $activeConversation = AiConversation::create([
                'user_id' => $user->id,
                'title' => 'New Market Research Chat',
                'language' => 'auto',
                'provider_key' => $this->registry->resolveActiveKey(),
                'model_name' => $this->registry->resolveActive()->modelName(),
            ]);
            $conversations = collect([$activeConversation]);
        } else {
            $activeConversation->load('messages');
        }

        $availability = $this->registry->isAiGloballyAvailable($activeConversation->provider_key);

        $authorizedDatasets = MarketData::query()
            ->when($user->isUser(), fn ($q) => $q->where('status', 'approved'))
            ->when($user->isContributor(), fn ($q) => $q->where(fn ($sub) => $sub->where('status', 'approved')->orWhere('user_id', $user->id)))
            ->when($user->isAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->where('status', '!=', 'draft')->orWhere('user_id', $user->id)))
            ->with(['product', 'category'])
            ->latest('data_date')
            ->limit(25)
            ->get();

        $importBatches = ImportBatch::query()
            ->when(!$user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->latest()
            ->limit(15)
            ->get();

        $suggestedQuestions = [
            'What are the latest Bitcoin, Gold, and USD-INR prices with sources and timestamps?',
            'Compare BTC-USD and ETH-USD performance over the last 30 days.',
            'Summarize the latest cryptocurrency and stock market news with publisher links.',
            'Find approved datasets and calculate verified price statistics.',
            'आज Bitcoin, Gold और USD-INR का ताज़ा रेट और सोर्स बताएं।',
            'USD se INR ka trend aur available agriculture datasets samjhao.',
        ];

        return view('ai.index', [
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
            'availability' => $availability,
            'hasAIPrivacyConsent' => $this->consent->hasAccepted($user),
            'authorizedDatasets' => $authorizedDatasets,
            'importBatches' => $importBatches,
            'suggestedQuestions' => $suggestedQuestions,
            'maxInputLength' => (int) config('ai.max_input_length', 1500),
        ]);
    }
}
