<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Contract for Phase 4 AI Assistant integration (ThinkLab-compatible).
 * Implementations must strictly enforce RBAC and dataset visibility per acting User.
 */
interface MarketIntelligenceContextInterface
{
    public function searchAuthorizedDatasets(User $user, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    public function getAuthorizedDatasetContext(User $user, int $datasetId): ?array;

    public function getLatestExternalQuotes(array $symbols = []): array;

    public function getRecentMarketNews(array $filters = [], int $limit = 10): array;

    public function getHistoricalMarketData(string $symbol, string $range = '30d'): array;

    public function getDataFreshnessSummary(): array;
}
