<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentoring_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('mode', 20)->default('in_person');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['mentor_id', 'starts_at']);
        });

        Schema::create('mentoring_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slot_id')->constrained('mentoring_slots')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->default('confirmed');
            $table->string('topic', 255)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['slot_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('mentoring_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('mentoring_bookings')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentoring_feedback');
        Schema::dropIfExists('mentoring_bookings');
        Schema::dropIfExists('mentoring_slots');
    }
};
