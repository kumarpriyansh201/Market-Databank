<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('market_data_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_data_id')->constrained('market_data')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['market_data_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_data_tag');
        Schema::dropIfExists('tags');
    }
};
