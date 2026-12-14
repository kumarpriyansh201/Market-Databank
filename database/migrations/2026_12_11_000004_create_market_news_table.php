<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_news', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 64)->unique();
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->string('publisher', 150);
            $table->string('category', 40); // stock_market, business_economy, technology, cryptocurrency, commodities, agriculture, international
            $table->string('url', 1000);
            $table->string('image_url', 1000)->nullable();
            $table->string('provider_key', 60)->default('rss_news');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->timestamps();

            $table->index(['category', 'published_at']);
            $table->index('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_news');
    }
};
