<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'has_local_password')) {
                $table->boolean('has_local_password')->default(true)->after('password');
            }
        });

        if (!Schema::hasTable('oauth_password_setup_tokens')) {
            Schema::create('oauth_password_setup_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        // Backfill Google-registered accounts that have not completed a local password reset.
        if (Schema::hasTable('audit_logs')) {
            $resetUserIds = DB::table('audit_logs')
                ->where('action', 'user.password_reset')
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();

            $query = DB::table('users')->whereNotNull('google_id');
            if ($resetUserIds !== []) {
                $query->whereNotIn('id', $resetUserIds);
            }
            $query->update(['has_local_password' => false]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_password_setup_tokens');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'has_local_password')) {
                $table->dropColumn('has_local_password');
            }
        });
    }
};
