<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->nullable()->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedInteger('validity_days')->default(365);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('learning_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('learning_courses')->cascadeOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::create('learning_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_id')->constrained('learning_modules')->cascadeOnDelete();
            $table->string('title');
            $table->string('type', 20)->default('video'); // video | audio | textbook
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('r2_prefix', 500)->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('is_free_preview')->default(false);
            $table->text('encryption_key')->nullable(); // encrypted cast
            $table->string('encryption_iv', 64)->nullable();
            $table->string('packaging_status', 20)->default('pending'); // pending | ready | failed
            $table->timestamps();

            $table->index(['module_id', 'position']);
        });

        Schema::create('learning_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 120);
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('course_id')->constrained('learning_courses')->restrictOnDelete();
            $table->foreignId('unlocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_reference', 120)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['owner_type', 'owner_id', 'course_id'], 'learning_enrollments_owner_course_idx');
        });

        Schema::create('learning_progress', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 120);
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'lesson_id'], 'learning_progress_owner_lesson_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_progress');
        Schema::dropIfExists('learning_enrollments');
        Schema::dropIfExists('learning_lessons');
        Schema::dropIfExists('learning_modules');
        Schema::dropIfExists('learning_courses');
    }
};
