<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('faculty_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->json('attachments')->nullable();
            $table->timestamp('published_at');
            $table->timestamps();

            $table->index(['batch_id', 'published_at']);
        });

        Schema::create('daily_update_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_update_id')->constrained('daily_updates')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamps();

            $table->unique(['daily_update_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_update_reads');
        Schema::dropIfExists('daily_updates');
    }
};
