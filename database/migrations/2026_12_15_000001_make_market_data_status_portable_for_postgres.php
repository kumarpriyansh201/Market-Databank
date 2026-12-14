<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('market_data')) {
            return;
        }

        // Laravel maps enum columns to varchar plus a generated CHECK on PostgreSQL.
        // The preceding workflow migration adds the `draft` state, so remove only
        // that obsolete constraint. Keep the column, all values and all rows intact.
        DB::statement('ALTER TABLE market_data DROP CONSTRAINT IF EXISTS market_data_status_check');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('market_data')) {
            return;
        }

        DB::statement("ALTER TABLE market_data ADD CONSTRAINT market_data_status_check CHECK (status IN ('draft', 'pending', 'approved', 'rejected'))");
    }
};
