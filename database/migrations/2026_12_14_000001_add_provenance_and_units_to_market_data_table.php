<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_data', function (Blueprint $table) {
            if (!Schema::hasColumn('market_data', 'provenance_type')) {
                $table->string('provenance_type', 32)->default('manual')->after('source_type');
                $table->index('provenance_type');
            }

            if (!Schema::hasColumn('market_data', 'measurement_unit')) {
                $table->string('measurement_unit', 50)->nullable()->after('max_price');
            }
        });

        // Mark feed-generated entries cleanly without altering existing price observations.
        DB::table('market_data')
            ->where('source_type', 'external_generated')
            ->update(['provenance_type' => 'external_generated']);

        // Explicitly tag legacy seeded demonstration rows (user_id=2 synthetic batch from 2026-03-31)
        // while preserving all original values, IDs, approval statuses, and timestamps.
        DB::table('market_data')
            ->where('user_id', 2)
            ->where('source_type', 'contributor')
            ->whereIn('source', ['Industry Survey', 'Official Bureau', 'Partner Dataset', 'Regulatory Filing'])
            ->where('created_at', '<', '2026-04-01 00:00:00')
            ->update(['provenance_type' => 'demonstration']);
    }

    public function down(): void
    {
        Schema::table('market_data', function (Blueprint $table) {
            if (Schema::hasColumn('market_data', 'measurement_unit')) {
                $table->dropColumn('measurement_unit');
            }
            if (Schema::hasColumn('market_data', 'provenance_type')) {
                $table->dropIndex(['provenance_type']);
                $table->dropColumn('provenance_type');
            }
        });
    }
};
