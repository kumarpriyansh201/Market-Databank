<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Register ECB/Gold-API providers and map direct EUR plus BTC/ETH assets; no quote/data rows are removed. */
    public function up(): void
    {
        if (!Schema::hasTable('market_providers')) {
            return;
        }

        $spec = config('markets.providers.ecb_reference', []);
        DB::table('market_providers')->insertOrIgnore([
            'provider_key' => 'ecb_reference',
            'name' => $spec['name'] ?? 'European Central Bank Statistics (Direct EUR Reference)',
            'is_enabled' => true,
            'requires_key' => false,
            'supported_categories' => json_encode(['currency'], JSON_THROW_ON_ERROR),
            'refresh_interval_minutes' => 1440,
            'export_permitted' => true,
            'attribution_text' => 'Source: ECB statistics. Direct EUR reference rate; reproduced without modification.',
            'metadata' => json_encode([
                'rate_limit_per_minute' => 10,
                'freshness_classification' => 'end_of_day',
                'supports_history' => true,
                'supported_ranges' => ['7d', '30d', '90d', '1y'],
                'attribution_url' => $spec['attribution_url'] ?? null,
                'terms_summary' => $spec['terms_summary'] ?? null,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('market_providers')->where('provider_key', 'gold_api')->update([
            'supported_categories' => json_encode(['commodity', 'crypto'], JSON_THROW_ON_ERROR),
            'attribution_text' => 'Spot metal and selected crypto prices via Gold-API (USD; as-is, source timestamp shown)',
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('market_assets')) {
            DB::table('market_assets')
                ->whereIn('symbol', ['EUR-INR', 'EUR-USD'])
                ->where('instrument_type', 'exchange_rate')
                ->update([
                    'primary_provider' => 'ecb_reference',
                    'fallback_provider' => null,
                    'updated_at' => now(),
                ]);
            DB::table('market_assets')->whereIn('symbol', ['BTC-USD', 'ETH-USD'])->update([
                'provider_symbol' => DB::raw("CASE WHEN symbol = 'BTC-USD' THEN 'BTC' ELSE 'ETH' END"),
                'exchange' => 'Gold-API Spot',
                'primary_provider' => 'gold_api',
                'fallback_provider' => null,
                'updated_at' => now(),
            ]);
        }
    }

    /** Roll the source mapping back without deleting provider, quote, or historical records. */
    public function down(): void
    {
        if (Schema::hasTable('market_assets')) {
            DB::table('market_assets')
                ->whereIn('symbol', ['EUR-INR', 'EUR-USD'])
                ->where('primary_provider', 'ecb_reference')
                ->update([
                    'primary_provider' => 'frankfurter',
                    'fallback_provider' => DB::raw("CASE WHEN symbol = 'EUR-INR' THEN 'twelve_data' WHEN symbol = 'EUR-USD' THEN 'twelve_data' ELSE fallback_provider END"),
                    'updated_at' => now(),
                ]);
            DB::table('market_assets')
                ->whereIn('symbol', ['BTC-USD', 'ETH-USD'])
                ->where('primary_provider', 'gold_api')
                ->update([
                    'provider_symbol' => DB::raw("CASE WHEN symbol = 'BTC-USD' THEN 'BTCUSDT' ELSE 'ETHUSDT' END"),
                    'exchange' => 'Binance / CoinGecko',
                    'primary_provider' => 'binance_public',
                    'fallback_provider' => 'coingecko',
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('market_providers')) {
            DB::table('market_providers')->where('provider_key', 'gold_api')->update([
                'supported_categories' => json_encode(['commodity'], JSON_THROW_ON_ERROR),
                'attribution_text' => 'Spot metal pricing via Gold-API (USD per troy ounce)',
                'updated_at' => now(),
            ]);
        }
    }
};
