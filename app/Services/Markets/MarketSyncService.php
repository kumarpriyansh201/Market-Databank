<?php

namespace App\Services\Markets;

use App\DTOs\MarketQuoteDTO;
use App\Models\ExternalMarketQuote;
use App\Models\ExternalPriceHistory;
use App\Models\MarketAsset;
use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Services\Markets\Providers\RssNewsProvider;
use Carbon\Carbon;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MarketSyncService
{
    public const CACHE_KEY_TICKER = 'markets:ticker:latest';

    public function __construct(
        private MarketProviderRegistry $registry,
        private RssNewsProvider $rssNewsProvider,
        private PriceAlertEvaluatorService $alertEvaluator,
        private MandiMarketService $mandiService,
    ) {
    }

    public function ensureCatalogueSeeded(): void
    {
        if (MarketProvider::query()->count() === 0 || MarketAsset::query()->count() === 0) {
            (new MarketCatalogueSeeder())->run();
        }
    }

    /**
     * @return array{synced_providers: int, updated_quotes: int, alerts_triggered: int, errors: array<string, string>}
     */
    public function syncAllDueProviders(bool $force = false): array
    {
        if (config('hosted_demo.enabled') && !config('hosted_demo.market_feeds_enabled', false)) {
            return [
                'synced_providers' => 0,
                'updated_quotes' => 0,
                'alerts_triggered' => 0,
                'errors' => ['hosted_demo' => 'External market feeds are disabled in hosted demo mode.'],
            ];
        }

        $this->ensureCatalogueSeeded();

        $summary = [
            'synced_providers' => 0,
            'updated_quotes' => 0,
            'alerts_triggered' => 0,
            'errors' => [],
        ];

        $providers = MarketProvider::query()
            ->where('is_enabled', true)
            ->where('provider_key', '!=', 'rss_news')
            ->get();

        foreach ($providers as $providerModel) {
            if (!$providerModel->allowsProductionSync()) {
                $summary['errors'][$providerModel->provider_key] = 'Blocked by production provider licensing policy.';
                Log::notice('Market provider synchronization blocked by production licensing policy.', [
                    'provider' => $providerModel->provider_key,
                ]);

                continue;
            }

            if (!$providerModel->isConfigured()) {
                continue;
            }

            if (!$force && $this->isFresh($providerModel)) {
                continue;
            }

            $result = $this->syncProvider($providerModel->provider_key, $force);
            $summary['synced_providers']++;
            $summary['updated_quotes'] += $result['updated_quotes'];
            $summary['alerts_triggered'] += $result['alerts_triggered'];
            if (!empty($result['error'])) {
                $summary['errors'][$providerModel->provider_key] = $result['error'];
            }
        }

        Cache::forget(self::CACHE_KEY_TICKER);
        Cache::forget(self::CACHE_KEY_TICKER . ':auth');
        Cache::forget(self::CACHE_KEY_TICKER . ':public');

        return $summary;
    }

    /**
     * @return array{status: string, updated_quotes: int, alerts_triggered: int, error: ?string}
     */
    public function syncProvider(string $providerKey, bool $force = false): array
    {
        if (config('hosted_demo.enabled') && !config('hosted_demo.market_feeds_enabled', false)) {
            return [
                'status' => 'disabled',
                'updated_quotes' => 0,
                'alerts_triggered' => 0,
                'error' => 'External market feeds are disabled in hosted demo mode.',
            ];
        }

        $this->ensureCatalogueSeeded();

        if ($providerKey === 'rss_news') {
            $newsResult = $this->syncNews($force);

            return [
                'status' => $newsResult['status'],
                'updated_quotes' => $newsResult['inserted'],
                'alerts_triggered' => 0,
                'error' => $newsResult['error'],
            ];
        }

        $lock = Cache::lock("market_sync_lock:{$providerKey}", 60);
        if (!$lock->get()) {
            return [
                'status' => 'skipped_locked',
                'updated_quotes' => 0,
                'alerts_triggered' => 0,
                'error' => null,
            ];
        }

        try {
            $providerModel = MarketProvider::query()->where('provider_key', $providerKey)->first();
            $adapter = $this->registry->get($providerKey);

            if (!$providerModel || !$adapter) {
                return ['status' => 'unknown_provider', 'updated_quotes' => 0, 'alerts_triggered' => 0, 'error' => 'Unknown provider.'];
            }

            if (!$providerModel->is_enabled) {
                return ['status' => 'disabled', 'updated_quotes' => 0, 'alerts_triggered' => 0, 'error' => 'Provider is disabled.'];
            }

            if (!$providerModel->allowsProductionSync()) {
                Log::notice('Market provider synchronization blocked by production licensing policy.', [
                    'provider' => $providerModel->provider_key,
                ]);

                return ['status' => 'license_restricted', 'updated_quotes' => 0, 'alerts_triggered' => 0, 'error' => 'Blocked by production provider licensing policy.'];
            }

            if (!$adapter->isConfigured()) {
                return ['status' => 'unconfigured', 'updated_quotes' => 0, 'alerts_triggered' => 0, 'error' => 'API key not configured in environment.'];
            }

            $primaryAssets = MarketAsset::query()
                ->with('latestQuote')
                ->where('is_active', true)
                ->where('primary_provider', $providerKey)
                ->get();

            $fallbackAssets = MarketAsset::query()
                ->with('latestQuote')
                ->where('is_active', true)
                ->where('fallback_provider', $providerKey)
                ->where('primary_provider', '!=', $providerKey)
                ->get();

            $updated = 0;
            $alerts = 0;
            $lastError = null;
            $mandiSyncUsedLocal = false;

            if ($providerKey === 'data_gov_in') {
                $mandiSync = $this->mandiService->syncDailyObservations();
                $mandiSyncUsedLocal = ($mandiSync['upserted'] ?? 0) > 0;
                if (!empty($mandiSync['error']) && !$mandiSyncUsedLocal) {
                    $lastError = $this->sanitizeError((string) $mandiSync['error'], $providerKey);
                }
            }

            $primaryRateLimited = false;

            foreach ($primaryAssets as $asset) {
                $tdStatus = $asset->metadata['twelve_data_status'] ?? null;
                if ($providerKey === 'twelve_data' && in_array($tdStatus, ['unavailable', 'plan_restricted'], true)) {
                    $this->markLastQuoteStaleOrUnavailable($asset, $providerKey);
                    continue;
                }

                $avStatus = $asset->metadata['alpha_vantage_status'] ?? null;
                if ($providerKey === 'alpha_vantage' && in_array($avStatus, ['unavailable', 'plan_restricted', 'not_tested', 'quota_reserved'], true)) {
                    continue;
                }

                try {
                    if ($providerKey === 'data_gov_in' && $mandiSyncUsedLocal) {
                        $quoteDto = $this->mandiService->buildAssetQuoteFromLocalObservations($asset);
                    } elseif ($providerKey === 'data_gov_in' && $lastError !== null) {
                        $quoteDto = null;
                    } else {
                        $quoteDto = $this->fetchDtoWithFallback($asset, $adapter, $primaryRateLimited);
                    }

                    if ($quoteDto !== null && $quoteDto->price !== null) {
                        $savedQuote = $this->persistQuote($asset, $quoteDto);
                        $updated++;
                        $alerts += $this->alertEvaluator->evaluateForQuote($asset, $savedQuote);
                    } else {
                        $this->markLastQuoteStaleOrUnavailable($asset, $providerKey);
                    }
                } catch (\Throwable $e) {
                    $lastError = $this->sanitizeError($e->getMessage(), $providerKey);
                    $this->markLastQuoteStaleOrUnavailable($asset, $providerKey);

                    if (str_contains(strtolower($e->getMessage()), 'rate limit')) {
                        $primaryRateLimited = true;
                        if (!filled($asset->fallback_provider) && $primaryAssets->whereNotNull('fallback_provider')->isEmpty()) {
                            break;
                        }
                    }
                }

                if (!$primaryRateLimited) {
                    if ($providerKey === 'twelve_data' && !app()->runningUnitTests()) {
                        usleep(120000);
                    } elseif ($providerKey === 'alpha_vantage' && !app()->runningUnitTests()) {
                        usleep(1250000);
                    }
                }
            }

            // Fallback sync: only fill missing, unavailable, or genuinely stale quotes without overwriting valid primary quotes.
            $hitRateLimit = $lastError !== null && str_contains(strtolower($lastError), 'rate limit');
            foreach ($fallbackAssets as $asset) {
                if ($hitRateLimit) {
                    break;
                }

                $latest = $asset->latestQuote;
                if (
                    $latest !== null
                    && $latest->price !== null
                    && !in_array($latest->resolvedFreshness(), ['stale', 'unavailable'], true)
                ) {
                    continue;
                }

                try {
                    $quoteDto = $adapter->fetchQuote($asset->symbol, $asset->currency, $asset);
                    if ($quoteDto !== null && $quoteDto->price !== null) {
                        $savedQuote = $this->persistQuote($asset, $quoteDto);
                        $updated++;
                        $alerts += $this->alertEvaluator->evaluateForQuote($asset, $savedQuote);
                    }
                } catch (\Throwable $e) {
                    $lastError ??= $this->sanitizeError($e->getMessage(), $providerKey);
                    if (str_contains(strtolower($e->getMessage()), 'rate limit')) {
                        break;
                    }
                }

                if ($providerKey === 'alpha_vantage' && !app()->runningUnitTests()) {
                    usleep(1250000);
                }
            }

            if ($updated > 0 && $lastError === null) {
                $providerModel->forceFill([
                    'last_synced_at' => now(),
                    'last_error' => null,
                    'consecutive_failures' => 0,
                    'rate_limit_remaining' => method_exists($adapter, 'lastRateLimitRemaining')
                        ? $adapter->lastRateLimitRemaining()
                        : $providerModel->rate_limit_remaining,
                ])->save();
            } elseif ($lastError !== null) {
                $providerModel->forceFill([
                    'last_failed_at' => now(),
                    'last_error' => $lastError,
                    'consecutive_failures' => $providerModel->consecutive_failures + 1,
                ])->save();
            } else {
                $providerModel->forceFill([
                    'last_synced_at' => now(),
                ])->save();
            }

            Cache::forget(self::CACHE_KEY_TICKER);
            Cache::forget(self::CACHE_KEY_TICKER . ':auth');
            Cache::forget(self::CACHE_KEY_TICKER . ':public');

            return [
                'status' => $lastError === null ? 'ok' : ($updated > 0 ? 'partial' : 'failed'),
                'updated_quotes' => $updated,
                'alerts_triggered' => $alerts,
                'error' => $lastError,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Fetches historical points from cache/DB or syncs from provider when supported.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOrSyncAssetHistory(MarketAsset $asset, string $range = '30d', bool $force = false): array
    {
        $providerKey = $this->resolveHistoryProviderKey($asset);
        if ($providerKey === null) {
            return [];
        }

        $providerModel = MarketProvider::query()->where('provider_key', $providerKey)->first();
        if ($providerModel && !$providerModel->allowsProductionSync()) {
            return [];
        }

        $days = match ($range) {
            '24h' => 1,
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            '1y' => 365,
            default => 30,
        };
        $interval = $range === '24h' ? '1h' : '1d';
        $cutoff = $range === '24h' ? now()->subHours(24) : now()->subDays($days);

        $cacheKey = "market_history:{$asset->id}:{$providerKey}:{$range}";
        if ($force) {
            Cache::forget($cacheKey);
        }

        $ttl = (int) config('markets.default_history_cache_ttl_seconds', 1800);

        return Cache::remember($cacheKey, $ttl, function () use ($asset, $providerKey, $interval, $days, $range, $cutoff, $force) {
            $adapter = $this->registry->get($providerKey);

            $existingCount = ExternalPriceHistory::query()
                ->where('market_asset_id', $asset->id)
                ->where('provider_key', $providerKey)
                ->where('interval', $interval)
                ->where('observed_at', '>=', $cutoff)
                ->count();

            $latestPoint = ExternalPriceHistory::query()
                ->where('market_asset_id', $asset->id)
                ->where('provider_key', $providerKey)
                ->where('interval', $interval)
                ->latest('observed_at')
                ->first();

            $needsRemoteFetch = $force
                || $existingCount === 0
                || !$latestPoint
                || ($interval === '1h' ? $latestPoint->updated_at->lt(now()->subMinutes(15)) : $latestPoint->updated_at->lt(now()->subHours(6)));

            if ($needsRemoteFetch && $adapter && $adapter->isConfigured() && $adapter->supportsHistory()) {
                try {
                    $limit = $range === '24h' ? 24 : $days;
                    $rows = $adapter->fetchHistory($asset->symbol, $interval, $limit, $asset);
                    $this->persistHistoryPoints($asset, $providerKey, $interval, $adapter->capabilities()['name'] ?? $providerKey, $rows);
                } catch (\Throwable) {
                    // Fall back safely to any previously stored points without fabricating observations.
                }
            }

            return ExternalPriceHistory::query()
                ->where('market_asset_id', $asset->id)
                ->where('provider_key', $providerKey)
                ->where('interval', $interval)
                ->where('observed_at', '>=', $cutoff)
                ->orderBy('observed_at')
                ->get()
                ->map(fn (ExternalPriceHistory $point) => [
                    'date' => $interval === '1h'
                        ? $point->observed_at->format('M d H:i')
                        : $point->observed_date->format('Y-m-d'),
                    'open' => $point->open,
                    'high' => $point->high,
                    'low' => $point->low,
                    'close' => $point->close,
                    'volume' => $point->volume,
                ])
                ->values()
                ->all();
        });
    }

    public function resolveHistoryProviderKey(MarketAsset $asset): ?string
    {
        foreach (array_filter([$asset->primary_provider, $asset->fallback_provider]) as $key) {
            if ($key === 'twelve_data' && in_array($asset->metadata['twelve_data_status'] ?? null, ['unavailable', 'plan_restricted'], true)) {
                continue;
            }

            $providerModel = MarketProvider::query()->where('provider_key', $key)->first();
            $adapter = $this->registry->get($key);

            if ($providerModel && (!$providerModel->is_enabled || !$providerModel->allowsProductionSync())) {
                continue;
            }
            if ($adapter && $adapter->isConfigured() && $adapter->supportsHistory()) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array{status: string, inserted: int, skipped_duplicates: int, error: ?string}
     */
    public function syncNews(bool $force = false): array
    {
        if (config('hosted_demo.enabled') && (!config('hosted_demo.market_feeds_enabled', false)
            || !config('hosted_demo.providers.rss_news', false))) {
            return [
                'status' => 'disabled',
                'inserted' => 0,
                'skipped_duplicates' => 0,
                'error' => 'External news feeds are disabled in hosted demo mode.',
            ];
        }

        $this->ensureCatalogueSeeded();

        $providerModel = MarketProvider::query()->where('provider_key', 'rss_news')->first();
        if ($providerModel && !$providerModel->is_enabled) {
            return ['status' => 'disabled', 'inserted' => 0, 'skipped_duplicates' => 0, 'error' => 'News provider is disabled.'];
        }

        if ($providerModel && !$providerModel->allowsProductionSync()) {
            Log::notice('RSS news synchronization blocked by production licensing policy.', ['provider' => 'rss_news']);

            return ['status' => 'license_restricted', 'inserted' => 0, 'skipped_duplicates' => 0, 'error' => 'Blocked by production provider licensing policy.'];
        }

        if (!$force && $providerModel && $this->isFresh($providerModel)) {
            return ['status' => 'cached', 'inserted' => 0, 'skipped_duplicates' => 0, 'error' => null];
        }

        $lock = Cache::lock('market_sync_lock:rss_news', 60);
        if (!$lock->get()) {
            return ['status' => 'skipped_locked', 'inserted' => 0, 'skipped_duplicates' => 0, 'error' => null];
        }

        try {
            $articles = $this->rssNewsProvider->fetchNews();
            $inserted = 0;
            $duplicates = 0;
            $now = now();

            foreach ($articles as $article) {
                $url = trim((string) ($article['url'] ?? ''));
                if (!UrlSafetyValidator::isSafeExternalUrl($url)) {
                    continue;
                }

                $hash = hash('sha256', $url);
                $exists = MarketNews::query()->where('url_hash', $hash)->exists();
                if ($exists) {
                    $duplicates++;
                    continue;
                }

                MarketNews::create([
                    'url_hash' => $hash,
                    'title' => $article['title'],
                    'summary' => $article['summary'] ?? null,
                    'publisher' => $article['publisher'],
                    'category' => array_key_exists($article['category'], MarketNews::CATEGORIES) ? $article['category'] : 'business_economy',
                    'url' => $url,
                    'image_url' => $article['image_url'] ?? null,
                    'provider_key' => 'rss_news',
                    'published_at' => $article['published_at'] ?? $now,
                    'retrieved_at' => $now,
                ]);

                $inserted++;
            }

            if ($providerModel) {
                $providerModel->forceFill([
                    'last_synced_at' => $now,
                    'last_error' => null,
                    'consecutive_failures' => 0,
                ])->save();
            }

            Cache::forget('markets:news:recent');

            return ['status' => 'ok', 'inserted' => $inserted, 'skipped_duplicates' => $duplicates, 'error' => null];
        } catch (\Throwable $e) {
            $err = $this->sanitizeError($e->getMessage(), 'rss_news');
            if ($providerModel) {
                $providerModel->forceFill([
                    'last_failed_at' => now(),
                    'last_error' => $err,
                    'consecutive_failures' => $providerModel->consecutive_failures + 1,
                ])->save();
            }

            return ['status' => 'failed', 'inserted' => 0, 'skipped_duplicates' => 0, 'error' => $err];
        } finally {
            $lock->release();
        }
    }

    public function persistQuote(MarketAsset $asset, MarketQuoteDTO $dto): ExternalMarketQuote
    {
        return DB::transaction(function () use ($asset, $dto) {
            $existingLatest = ExternalMarketQuote::query()
                ->where('market_asset_id', $asset->id)
                ->where('is_latest', true)
                ->first();

            // Never overwrite a valid quote with a null price or an older provider timestamp.
            if ($existingLatest && $existingLatest->price !== null) {
                if ($dto->price === null) {
                    return $existingLatest;
                }

                if (
                    $existingLatest->provider_timestamp
                    && $dto->providerTimestamp->lt($existingLatest->provider_timestamp)
                    && $existingLatest->resolvedFreshness() !== 'unavailable'
                ) {
                    return $existingLatest;
                }
            }

            ExternalMarketQuote::query()
                ->where('market_asset_id', $asset->id)
                ->where('is_latest', true)
                ->update(['is_latest' => false]);

            return ExternalMarketQuote::create([
                'market_asset_id' => $asset->id,
                'provider_key' => $dto->providerKey ?? $asset->primary_provider,
                'price' => $dto->price,
                'absolute_change' => $dto->priceChange,
                'percentage_change' => $dto->percentageChange,
                'open_price' => $dto->open,
                'high_price' => $dto->high,
                'low_price' => $dto->low,
                'previous_close' => $dto->previousClose,
                'volume' => $dto->volume,
                'currency' => $dto->currency,
                'source_name' => $dto->source,
                'market_status' => $dto->marketStatus,
                'freshness_status' => $dto->freshnessStatus,
                'provider_timestamp' => $dto->providerTimestamp,
                'retrieved_at' => $dto->retrievedAt,
                'is_latest' => true,
                'raw_meta' => $dto->meta ?: null,
            ]);
        });
    }

    private function fetchDtoWithFallback(MarketAsset $asset, $primaryAdapter, bool $skipPrimary = false): ?MarketQuoteDTO
    {
        $primaryException = null;
        if (!$skipPrimary) {
            try {
                $dto = $primaryAdapter->fetchQuote($asset->symbol, $asset->currency, $asset);
                if ($dto !== null && $dto->price !== null) {
                    return $dto;
                }
            } catch (\Throwable $e) {
                $primaryException = $e;
            }
        }

        $fallbackException = null;
        if (filled($asset->fallback_provider)) {
            $fallbackModel = MarketProvider::query()->where('provider_key', $asset->fallback_provider)->first();
            $fallbackAdapter = $this->registry->get($asset->fallback_provider);

            if ($fallbackModel && $fallbackModel->is_enabled && $fallbackAdapter && $fallbackAdapter->isConfigured()) {
                try {
                    $fallbackDto = $fallbackAdapter->fetchQuote($asset->symbol, $asset->currency, $asset);
                    if ($fallbackDto !== null && $fallbackDto->price !== null) {
                        return $fallbackDto;
                    }
                } catch (\Throwable $e) {
                    $fallbackException = $e;
                }
            }
        }

        if ($primaryException !== null) {
            throw $primaryException;
        }

        if ($fallbackException !== null) {
            throw $fallbackException;
        }

        return null;
    }

    private function markLastQuoteStaleOrUnavailable(MarketAsset $asset, string $providerKey): void
    {
        $latest = ExternalMarketQuote::query()
            ->where('market_asset_id', $asset->id)
            ->where('is_latest', true)
            ->first();

        if ($latest && $latest->price !== null) {
            $latest->forceFill(['freshness_status' => 'stale'])->save();
            return;
        }

        if (!$latest) {
            ExternalMarketQuote::create([
                'market_asset_id' => $asset->id,
                'provider_key' => $providerKey,
                'price' => null,
                'currency' => $asset->currency,
                'source_name' => $providerKey,
                'freshness_status' => 'unavailable',
                'retrieved_at' => now(),
                'is_latest' => true,
            ]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function persistHistoryPoints(MarketAsset $asset, string $providerKey, string $interval, string $sourceName, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $now = now();
        $upsertRows = [];
        foreach ($rows as $row) {
            if (!isset($row['close']) || !is_numeric($row['close'])) {
                continue;
            }
            $observedAt = !empty($row['observed_at'])
                ? Carbon::parse((string) $row['observed_at'], 'UTC')
                : Carbon::parse((string) $row['date'], 'UTC');

            $upsertRows[] = [
                'market_asset_id' => $asset->id,
                'provider_key' => $providerKey,
                'interval' => $interval,
                'observed_date' => $observedAt->toDateString(),
                'observed_at' => $observedAt->toDateTimeString(),
                'open' => $row['open'] ?? null,
                'high' => $row['high'] ?? null,
                'low' => $row['low'] ?? null,
                'close' => (float) $row['close'],
                'volume' => $row['volume'] ?? null,
                'currency' => $asset->currency,
                'source_name' => $sourceName,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($upsertRows !== []) {
            ExternalPriceHistory::query()->upsert(
                $upsertRows,
                ['market_asset_id', 'provider_key', 'interval', 'observed_at'],
                ['open', 'high', 'low', 'close', 'volume', 'source_name', 'updated_at']
            );
        }
    }

    private function isFresh(MarketProvider $provider): bool
    {
        if (!$provider->last_synced_at) {
            return false;
        }

        $minutes = max(1, (int) $provider->refresh_interval_minutes);

        return $provider->last_synced_at->diffInMinutes(now()) < $minutes;
    }

    private function sanitizeError(string $message, string $providerKey): string
    {
        $clean = preg_replace('/([a-z0-9_]*key|token|apikey)=[^&\s]+/i', '$1=[REDACTED]', $message) ?? $message;

        return mb_substr("[{$providerKey}] {$clean}", 0, 400);
    }
}
