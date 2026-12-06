<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'call_sync_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('call_sync_enabled')->default(true)->after('last_call_sync_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'call_sync_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('call_sync_enabled');
            });
        }
    }
};
