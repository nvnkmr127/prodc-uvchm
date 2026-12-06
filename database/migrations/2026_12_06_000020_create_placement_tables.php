<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placement_opportunities', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('employer');
            $table->string('country', 100)->default('India');
            $table->string('type', 20)->default('job'); // job | internship
            $table->text('description')->nullable();
            $table->json('eligibility')->nullable();
            $table->date('deadline')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'deadline']);
        });

        Schema::create('placement_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')->constrained('placement_opportunities')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('applied');
            $table->string('offer_r2_key', 500)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();

            $table->unique(['opportunity_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placement_applications');
        Schema::dropIfExists('placement_opportunities');
    }
};
