<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_watchlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('market_asset_id')->constrained('market_assets')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'market_asset_id']);
        });

        Schema::create('price_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('market_asset_id')->constrained('market_assets')->cascadeOnDelete();
            $table->string('condition', 10); // above, below
            $table->decimal('target_price', 18, 6);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_triggered_at')->nullable();
            $table->unsignedInteger('cooldown_minutes')->default(60);
            $table->unsignedInteger('trigger_count')->default(0);
            $table->timestamps();

            $table->index(['market_asset_id', 'is_active']);
            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_alerts');
        Schema::dropIfExists('market_watchlists');
    }
};
