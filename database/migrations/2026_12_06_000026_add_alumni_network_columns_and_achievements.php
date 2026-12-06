<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('alumni_city')->nullable()->after('job_title');
            $table->string('alumni_country')->nullable()->after('alumni_city');
            $table->string('alumni_status', 20)->nullable()->after('alumni_country');
            $table->timestamp('alumni_approved_at')->nullable()->after('alumni_status');
            $table->foreignId('alumni_approved_by')->nullable()->after('alumni_approved_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('alumni_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('achieved_on')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['student_id', 'is_public']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni_achievements');

        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('alumni_approved_by');
            $table->dropColumn([
                'alumni_city',
                'alumni_country',
                'alumni_status',
                'alumni_approved_at',
            ]);
        });
    }
};
