<?php

namespace App\Console\Commands;

use App\Services\Markets\MarketSyncService;
use Illuminate\Console\Command;

class SyncMarketNewsCommand extends Command
{
    protected $signature = 'markets:sync-news {--force : Ignore refresh interval}';

    protected $description = 'Synchronize financial and market RSS news feeds with deduplication';

    public function handle(MarketSyncService $syncService): int
    {
        $res = $syncService->syncNews((bool) $this->option('force'));
        $this->info("News sync status={$res['status']}, inserted={$res['inserted']}, duplicates_skipped={$res['skipped_duplicates']}");

        if (!empty($res['error'])) {
            $this->warn("Error: {$res['error']}");

            return $res['status'] === 'license_restricted' ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
