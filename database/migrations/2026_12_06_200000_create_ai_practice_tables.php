<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->string('type', 10); // mcq, short
            $table->text('question');
            $table->json('options')->nullable(); // MCQ only
            $table->text('answer');
            $table->text('explanation')->nullable();
            $table->string('difficulty', 10)->default('medium'); // easy, medium, hard
            $table->json('topic_tags')->nullable();
            $table->string('status', 10)->default('draft'); // draft, approved, rejected
            $table->string('generated_by', 10)->default('ai'); // ai, faculty
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['lesson_id', 'status']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->morphs('owner'); // Student or Learner
            $table->json('lesson_ids');
            $table->unsignedSmallInteger('score')->default(0);
            $table->unsignedSmallInteger('max_score')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['owner_type', 'owner_id', 'created_at']);
        });

        Schema::create('quiz_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('lesson_questions')->restrictOnDelete();
            $table->text('response')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->unsignedTinyInteger('ai_score')->nullable();
            $table->text('ai_feedback')->nullable();
            $table->timestamps();
        });

        Schema::create('interview_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('role', 60);
            $table->unsignedTinyInteger('minutes')->default(10);
            $table->json('lesson_ids')->nullable();
            $table->string('status', 12)->default('active'); // active, finished, abandoned
            $table->json('scores')->nullable(); // accuracy, clarity, professionalism, confidence
            $table->text('summary')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('tokens_used')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'created_at']);
        });

        Schema::create('interview_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('question');
            $table->foreignId('question_id')->nullable()->constrained('lesson_questions')->nullOnDelete();
            $table->text('answer')->nullable();
            $table->text('feedback')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_turns');
        Schema::dropIfExists('interview_sessions');
        Schema::dropIfExists('quiz_attempt_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('lesson_questions');
    }
};
