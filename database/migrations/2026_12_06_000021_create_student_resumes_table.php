<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_resumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('profile')->nullable();
            $table->text('ai_summary')->nullable();
            $table->timestamp('ai_generated_at')->nullable();
            $table->unsignedTinyInteger('template_no')->default(1);
            $table->string('r2_key', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_resumes');
    }
};
