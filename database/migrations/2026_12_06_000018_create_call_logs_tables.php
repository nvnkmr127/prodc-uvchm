<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'last_call_sync_at')) {
                $table->timestamp('last_call_sync_at')->nullable()->after('is_available');
            }
        });

        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_id', 120)->nullable();
            $table->string('phone_hash', 64)->index();
            $table->string('phone_last4', 4)->nullable();
            $table->string('external_ref', 191);
            $table->string('direction', 20); // outgoing | incoming
            $table->timestamp('started_at')->index();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('sim_label', 60)->nullable();
            $table->foreignId('follow_up_id')->nullable()->constrained('follow_ups')->nullOnDelete();
            $table->string('deleted_reason', 255)->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['user_id', 'external_ref']);
            $table->index(['user_id', 'started_at']);
        });

        Schema::create('call_log_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->constrained('call_logs')->cascadeOnDelete();
            $table->string('linkable_type', 120);
            $table->unsignedBigInteger('linkable_id');
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();

            $table->index(['linkable_type', 'linkable_id']);
            $table->index(['student_id', 'started_at']);
        });

        Schema::create('call_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_log_id')->unique()->constrained('call_logs')->cascadeOnDelete();
            $table->string('r2_key', 500);
            $table->string('original_name', 255);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delete_after')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_recordings');
        Schema::dropIfExists('call_log_links');
        Schema::dropIfExists('call_logs');

        if (Schema::hasColumn('users', 'last_call_sync_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('last_call_sync_at');
            });
        }
    }
};
