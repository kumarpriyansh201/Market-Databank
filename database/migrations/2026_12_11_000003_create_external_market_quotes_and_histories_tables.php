<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_market_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_asset_id')->constrained('market_assets')->cascadeOnDelete();
            $table->string('provider_key', 60);
            $table->decimal('price', 18, 6)->nullable();
            $table->decimal('absolute_change', 18, 6)->nullable();
            $table->decimal('percentage_change', 10, 4)->nullable();
            $table->decimal('open_price', 18, 6)->nullable();
            $table->decimal('high_price', 18, 6)->nullable();
            $table->decimal('low_price', 18, 6)->nullable();
            $table->decimal('previous_close', 18, 6)->nullable();
            $table->decimal('volume', 22, 4)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->string('source_name', 120);
            $table->string('market_status', 40)->nullable();
            $table->string('freshness_status', 30)->default('unavailable'); // real_time, delayed, latest_available, end_of_day, stale, unavailable
            $table->timestamp('provider_timestamp')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->boolean('is_latest')->default(true);
            $table->json('raw_meta')->nullable();
            $table->timestamps();

            $table->index(['market_asset_id', 'is_latest']);
            $table->index(['provider_key', 'retrieved_at']);
        });

        Schema::create('external_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_asset_id')->constrained('market_assets')->cascadeOnDelete();
            $table->string('provider_key', 60);
            $table->string('interval', 16)->default('1d');
            $table->date('observed_date');
            $table->timestamp('observed_at');
            $table->decimal('open', 18, 6)->nullable();
            $table->decimal('high', 18, 6)->nullable();
            $table->decimal('low', 18, 6)->nullable();
            $table->decimal('close', 18, 6);
            $table->decimal('volume', 22, 4)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->string('source_name', 120);
            $table->timestamps();

            $table->unique(['market_asset_id', 'provider_key', 'interval', 'observed_at'], 'ext_history_unique_point');
            $table->index(['market_asset_id', 'interval', 'observed_date'], 'ext_history_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_price_histories');
        Schema::dropIfExists('external_market_quotes');
    }
};
