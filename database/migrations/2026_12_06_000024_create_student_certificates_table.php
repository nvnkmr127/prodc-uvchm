<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 120);
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('course_id')->constrained('learning_courses')->restrictOnDelete();
            $table->string('kind', 20)->default('student'); // student | online
            $table->string('verify_code', 64)->unique();
            $table->string('r2_key', 500)->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'course_id'], 'student_certificates_owner_course_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_certificates');
    }
};
