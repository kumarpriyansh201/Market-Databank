<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dataset_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_data_id')->constrained('market_data')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('review')->nullable();
            $table->boolean('is_approved')->default(true);
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->unique(['market_data_id', 'user_id']);
            $table->index(['market_data_id', 'is_approved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_reviews');
    }
};
