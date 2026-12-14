<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_provider_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('provider_key', 40)->unique();
            $table->string('name', 120);
            $table->boolean('is_enabled')->default(true);
            $table->string('model_name', 80)->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->unsignedBigInteger('prompt_tokens_total')->default(0);
            $table->unsignedBigInteger('completion_tokens_total')->default(0);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->text('last_error')->nullable();
            $table->integer('rate_limit_remaining')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_provider_statuses');
    }
};
