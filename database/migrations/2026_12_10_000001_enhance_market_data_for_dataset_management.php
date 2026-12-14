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
            $table->string('title')->nullable()->after('user_id');
            $table->text('description')->nullable()->after('title');
            $table->string('source_url')->nullable()->after('source');

            $table->index(['status', 'data_date'], 'market_data_status_date_idx');
            $table->index(['category_id', 'status'], 'market_data_category_status_idx');
            $table->index(['location_id', 'status'], 'market_data_location_status_idx');
            $table->index('source', 'market_data_source_idx');
            $table->index('title', 'market_data_title_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE market_data MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending'");
        } else {
            // PostgreSQL implements Laravel enums as VARCHAR plus a CHECK. Drop
            // that generated constraint before changing the enum-backed column
            // to a free-form status string; otherwise ALTER COLUMN fails because
            // the check depends on its current type.
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE market_data DROP CONSTRAINT IF EXISTS market_data_status_check');
            }

            Schema::table('market_data', function (Blueprint $table) {
                $table->string('status', 20)->default('pending')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('market_data')->where('status', 'draft')->update(['status' => 'pending']);
            DB::statement("ALTER TABLE market_data MODIFY COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('market_data', function (Blueprint $table) {
            $table->dropIndex('market_data_status_date_idx');
            $table->dropIndex('market_data_category_status_idx');
            $table->dropIndex('market_data_location_status_idx');
            $table->dropIndex('market_data_source_idx');
            $table->dropIndex('market_data_title_idx');
            $table->dropColumn(['title', 'description', 'source_url']);
        });
    }
};
