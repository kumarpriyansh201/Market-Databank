<?php

namespace App\Services\Markets;

use App\Contracts\MarketIntelligenceContextInterface;
use App\Models\ExternalMarketQuote;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class MarketIntelligenceContextService implements MarketIntelligenceContextInterface
{
    public function __construct(
        private MarketSyncService $syncService,
    ) {
    }

    public function searchAuthorizedDatasets(User $user, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = MarketData::query()->with(['category', 'product', 'location', 'tags', 'user']);
        $this->applyAuthorizationScope($query, $user);

        if (empty($filters['include_demo'])) {
            $query->excludingDemonstration();
        }

        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('source', 'like', "%{$term}%")
                    ->orWhereHas('product', fn (Builder $pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        return $query->latest('data_date')->paginate(max(1, min(50, $perPage)));
    }

    public function getAuthorizedDatasetContext(User $user, int $datasetId): ?array
    {
        $dataset = MarketData::query()
            ->with(['category', 'product', 'location', 'tags', 'user'])
            ->find($datasetId);

        if (!$dataset || !$user->can('view', $dataset)) {
            return null;
        }

        return [
            'id' => $dataset->id,
            'title' => $dataset->display_title,
            'description' => $dataset->description,
            'status' => $dataset->status,
            'source_type' => $dataset->source_type ?? 'contributor',
            'provenance_type' => $dataset->provenance_type ?? 'manual',
            'provenance_label' => $dataset->provenanceLabel(),
            'is_demonstration' => $dataset->isDemonstration(),
            'category' => $dataset->category?->name,
            'product' => $dataset->product?->name,
            'measurement_unit' => $dataset->resolvedUnit(),
            'location' => $dataset->location?->name,
            'price' => (float) $dataset->price,
            'formatted_value' => $dataset->formatMeasurement($dataset->price),
            'min_price' => (float) $dataset->min_price,
            'max_price' => (float) $dataset->max_price,
            'data_date' => $dataset->data_date?->toDateString(),
            'source' => $dataset->resolvedSourceLabel(),
            'source_url' => $dataset->source_url,
            'tags' => $dataset->tags->pluck('name')->values()->all(),
            'updated_at' => $dataset->updated_at?->toIso8601String(),
        ];
    }

    public function getLatestExternalQuotes(array $symbols = []): array
    {
        $query = MarketAsset::query()
            ->where('is_active', true)
            ->with('latestQuote');

        if ($symbols !== []) {
            $normalized = array_map(fn ($s) => strtoupper(trim((string) $s)), $symbols);
            $query->whereIn('symbol', $normalized);
        }

        return $query->get()->map(function (MarketAsset $asset) {
            /** @var ExternalMarketQuote|null $quote */
            $quote = $asset->latestQuote;

            return [
                'symbol' => $asset->symbol,
                'display_symbol' => $asset->shortTickerSymbol(),
                'display_label' => $asset->displayTickerLabel(),
                'name' => $asset->name,
                'category' => $asset->category,
                'instrument_type' => $asset->instrument_type,
                'exchange' => $asset->exchange,
                'currency' => $quote?->currency ?? $asset->currency,
                'unit' => $asset->unit,
                'price' => $quote?->price,
                'absolute_change' => $quote?->absolute_change,
                'percentage_change' => $quote?->percentage_change,
                'source' => $quote?->source_name ?? $asset->primary_provider,
                'provider_key' => $quote?->provider_key ?? $asset->primary_provider,
                'public_display_permitted' => $asset->allowsPublicDisplay($quote),
                'ai_transmission_permitted' => $asset->allowsAiTransmission($quote),
                'freshness_status' => $quote ? $quote->resolvedFreshness() : 'unavailable',
                'freshness_label' => $quote ? $quote->freshnessLabel() : 'Unavailable',
                'provider_timestamp' => $quote?->provider_timestamp?->toIso8601String(),
                'retrieved_at' => $quote?->retrieved_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    public function getRecentMarketNews(array $filters = [], int $limit = 10): array
    {
        $query = MarketNews::query()->orderByDesc('published_at')->orderByDesc('id');

        if (!empty($filters['category']) && array_key_exists($filters['category'], MarketNews::CATEGORIES)) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('summary', 'like', "%{$term}%");
            });
        }

        return $query->limit(max(1, min(50, $limit)))->get()->map(fn (MarketNews $item) => [
            'title' => $item->title,
            'summary' => $item->summary,
            'publisher' => $item->publisher,
            'category' => $item->category,
            'url' => $item->url,
            'published_at' => $item->published_at?->toIso8601String(),
        ])->values()->all();
    }

    public function getHistoricalMarketData(string $symbol, string $range = '30d'): array
    {
        $asset = MarketAsset::query()->where('symbol', strtoupper(trim($symbol)))->first();
        if (!$asset) {
            return [];
        }

        return [
            'symbol' => $asset->symbol,
            'name' => $asset->name,
            'currency' => $asset->currency,
            'range' => $range,
            'source_provider' => $this->syncService->resolveHistoryProviderKey($asset),
            'points' => $this->syncService->getOrSyncAssetHistory($asset, $range),
        ];
    }

    public function getDataFreshnessSummary(): array
    {
        return MarketProvider::query()
            ->orderBy('name')
            ->get()
            ->map(fn (MarketProvider $provider) => [
                'provider_key' => $provider->provider_key,
                'name' => $provider->name,
                'enabled' => $provider->is_enabled,
                'configured' => $provider->isConfigured(),
                'freshness' => $provider->cacheFreshnessLabel(),
                'public_display_permitted' => $provider->allowsPublicDisplay(),
                'ai_transmission_permitted' => $provider->allowsAiTransmission(),
                'export_permitted' => $provider->export_permitted,
                'last_synced_at' => $provider->last_synced_at?->toIso8601String(),
                'attribution_text' => $provider->attribution_text,
            ])
            ->values()
            ->all();
    }

    private function applyAuthorizationScope(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            // Match MarketDataPolicy: Admins may inspect all non-draft datasets plus their own drafts.
            $query->where(function (Builder $q) use ($user) {
                $q->where('status', '!=', 'draft')
                    ->orWhere('user_id', $user->id);
            });

            return;
        }

        if ($user->isContributor()) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('status', 'approved')
                    ->orWhere('user_id', $user->id);
            });

            return;
        }

        $query->where('status', 'approved');
    }
}
