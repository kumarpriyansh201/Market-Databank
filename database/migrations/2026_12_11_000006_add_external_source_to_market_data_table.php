<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_data', function (Blueprint $table) {
            $table->string('source_type', 40)->default('contributor')->after('status');
            $table->foreignId('market_asset_id')->nullable()->after('import_batch_id')->constrained('market_assets')->nullOnDelete();
            $table->index('source_type');
        });
    }

    public function down(): void
    {
        Schema::table('market_data', function (Blueprint $table) {
            $table->dropConstrainedForeignId('market_asset_id');
            $table->dropIndex(['source_type']);
            $table->dropColumn('source_type');
        });
    }
};
