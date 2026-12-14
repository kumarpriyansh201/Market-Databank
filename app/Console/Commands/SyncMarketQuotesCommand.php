<?php

namespace App\Console\Commands;

use App\Services\Markets\MarketSyncService;
use Illuminate\Console\Command;

class SyncMarketQuotesCommand extends Command
{
    protected $signature = 'markets:sync {--provider= : Specific provider key to sync} {--force : Ignore refresh interval}';

    protected $description = 'Synchronize external market quotes and evaluate price alerts';

    public function handle(MarketSyncService $syncService): int
    {
        $force = (bool) $this->option('force');
        $provider = $this->option('provider');

        if (is_string($provider) && $provider !== '') {
            $res = $syncService->syncProvider($provider, $force);
            $this->info("Provider [{$provider}] status={$res['status']}, quotes={$res['updated_quotes']}, alerts={$res['alerts_triggered']}");
            if (!empty($res['error'])) {
                $this->warn("Error: {$res['error']}");
            }

            return !empty($res['error']) && $res['status'] !== 'license_restricted'
                ? self::FAILURE
                : self::SUCCESS;
        }

        $summary = $syncService->syncAllDueProviders($force);
        $this->info("Synced {$summary['synced_providers']} provider(s), updated {$summary['updated_quotes']} quote(s), triggered {$summary['alerts_triggered']} alert(s).");

        $hasProviderFailure = false;
        foreach ($summary['errors'] as $key => $error) {
            $this->warn("Provider [{$key}]: {$error}");
            $hasProviderFailure = $hasProviderFailure || $error !== 'Blocked by production provider licensing policy.';
        }

        return $hasProviderFailure ? self::FAILURE : self::SUCCESS;
    }
}
