<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_alerts', function (Blueprint $table) {
            if (!Schema::hasColumn('price_alerts', 'notify_email')) {
                $table->boolean('notify_email')->default(false)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('price_alerts', function (Blueprint $table) {
            if (Schema::hasColumn('price_alerts', 'notify_email')) {
                $table->dropColumn('notify_email');
            }
        });
    }
};
