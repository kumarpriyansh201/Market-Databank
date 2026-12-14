<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_assets', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 40)->unique();
            $table->string('provider_symbol', 80)->nullable();
            $table->string('name', 160);
            $table->string('category', 40); // indian_equity, global_equity, crypto, commodity, currency, agriculture
            $table->string('instrument_type', 40)->default('spot'); // spot, equity, index, exchange_rate, commodity_spot, futures, mandi
            $table->string('exchange', 80)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->string('unit', 40)->nullable();
            $table->string('primary_provider', 60);
            $table->string('fallback_provider', 60)->nullable();
            $table->unsignedTinyInteger('precision')->default(2);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_benchmark')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['category', 'is_active']);
            $table->index(['primary_provider', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_assets');
    }
};
