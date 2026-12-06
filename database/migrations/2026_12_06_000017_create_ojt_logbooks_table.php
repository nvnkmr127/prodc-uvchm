<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ojt_logbooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('hotel', 255);
            $table->string('department', 120);
            $table->date('log_date');
            $table->text('activities');
            $table->string('supervisor_photo_r2_key', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'log_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ojt_logbooks');
    }
};
