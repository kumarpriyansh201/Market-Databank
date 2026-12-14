<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_assets')) {
            return;
        }

        $legacyInfy = DB::table('market_assets')
            ->where('symbol', 'INFY.BSE')
            ->where('exchange', 'NSE')
            ->first();

        if ($legacyInfy && !DB::table('market_assets')->where('symbol', 'INFY.NSE')->exists()) {
            // Preserve the existing asset ID & genuine NSE historical quotes/bars on INFY.NSE
            // without cross-exchange BSE contamination.
            DB::table('market_assets')
                ->where('id', $legacyInfy->id)
                ->update([
                    'symbol' => 'INFY.NSE',
                    'provider_symbol' => 'INFY:NSE',
                    'name' => 'Infosys Ltd (NSE)',
                    'exchange' => 'NSE',
                    'primary_provider' => 'twelve_data',
                    'fallback_provider' => null,
                    'metadata' => json_encode([
                        'twelve_data_status' => 'supported',
                        'status_note' => 'NSE cash quote & history via Twelve Data (separated from INFY.BSE to preserve exchange identity).',
                    ]),
                    'updated_at' => now(),
                ]);
        }

        if (!DB::table('market_assets')->where('symbol', 'INFY.BSE')->exists()) {
            DB::table('market_assets')->insert([
                'symbol' => 'INFY.BSE',
                'provider_symbol' => 'INFY.BSE',
                'name' => 'Infosys Ltd (BSE)',
                'category' => 'indian_equity',
                'instrument_type' => 'equity',
                'exchange' => 'BSE',
                'currency' => 'INR',
                'unit' => 'share',
                'primary_provider' => 'alpha_vantage',
                'fallback_provider' => null,
                'precision' => 2,
                'is_active' => true,
                'is_benchmark' => false,
                'metadata' => json_encode([
                    'twelve_data_status' => 'plan_restricted',
                    'alpha_vantage_status' => 'supported',
                    'status_note' => 'End-of-day BSE quote & daily history via Alpha Vantage (separate exchange entity from INFY.NSE).',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive rollback intentionally retains reconciled historical assets.
    }
};
