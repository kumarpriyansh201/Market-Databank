<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_providers', function (Blueprint $table) {
            $table->id();
            $table->string('provider_key', 60)->unique();
            $table->string('name', 150);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('requires_key')->default(false);
            $table->json('supported_categories');
            $table->unsignedInteger('refresh_interval_minutes')->default(5);
            $table->boolean('export_permitted')->default(false);
            $table->string('attribution_text', 255)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->integer('rate_limit_remaining')->nullable();
            $table->timestamp('rate_limit_reset_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_providers');
    }
};
