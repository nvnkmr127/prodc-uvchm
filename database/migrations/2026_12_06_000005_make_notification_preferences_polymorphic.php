<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->string('notifiable_type')->nullable()->after('user_id');
            $table->unsignedBigInteger('notifiable_id')->nullable()->after('notifiable_type');
            $table->index(['notifiable_type', 'notifiable_id'], 'idx_preferences_notifiable');
            $table->unique(
                ['notifiable_type', 'notifiable_id', 'notification_type', 'category'],
                'idx_notifiable_preferences_unique'
            );
        });

        // Backfill existing user_id rows
        DB::table('notification_preferences')
            ->whereNotNull('user_id')
            ->whereNull('notifiable_id')
            ->update([
                'notifiable_type' => User::class,
                'notifiable_id' => DB::raw('user_id'),
            ]);

        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->dropUnique('idx_notifiable_preferences_unique');
            $table->dropIndex('idx_preferences_notifiable');
            $table->dropColumn(['notifiable_type', 'notifiable_id']);
        });
    }
};
