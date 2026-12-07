<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_transcripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->string('language', 5)->default('en');
            $table->json('segments')->nullable();
            $table->string('source', 20);
            $table->longText('text');
            $table->unsignedInteger('word_count')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['lesson_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_transcripts');
    }
};
