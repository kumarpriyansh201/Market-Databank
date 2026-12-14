<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mandi_prices', function (Blueprint $table) {
            $table->id();
            $table->string('state', 100)->index();
            $table->string('district', 120)->index();
            $table->string('market', 160)->index();
            $table->string('commodity', 160)->index();
            $table->string('variety', 120)->default('Standard');
            $table->string('grade', 80)->default('FAQ');
            $table->decimal('min_price', 12, 2)->nullable();
            $table->decimal('max_price', 12, 2)->nullable();
            $table->decimal('modal_price', 12, 2)->nullable();
            $table->string('currency', 8)->default('INR');
            $table->string('unit', 32)->default('quintal');
            $table->date('arrival_date')->index();
            $table->string('source_name', 120)->default('AGMARKNET / data.gov.in');
            $table->string('resource_id', 64)->default('9ef84268-d588-465a-a308-a864a43d0070');
            $table->char('record_hash', 64)->unique();
            $table->timestamp('retrieved_at')->index();
            $table->timestamps();

            $table->index(['state', 'commodity', 'arrival_date'], 'mandi_state_comm_date_idx');
            $table->index(['commodity', 'arrival_date'], 'mandi_comm_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mandi_prices');
    }
};
