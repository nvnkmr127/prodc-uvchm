<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syllabus_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_term_id')->nullable()->constrained('course_terms')->nullOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('unit_number')->default(1);
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('hours')->nullable();
            $table->boolean('is_practical')->default(false);
            $table->boolean('is_completed')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['course_id', 'course_term_id', 'subject_id'], 'syllabus_course_term_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('syllabus_items');
    }
};
