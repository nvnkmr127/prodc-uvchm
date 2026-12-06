<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StudentAlumniTest extends TestCase
{
    use RefreshDatabase;

    public function test_alumni_directory_only_returns_approved_graduated_students_and_filters(): void
    {
        $course = Course::factory()->create(['name' => 'Culinary Arts']);
        $batchA = Batch::factory()->create(['course_id' => $course->id, 'name' => '2024-A']);
        $batchB = Batch::factory()->create(['course_id' => $course->id, 'name' => '2024-B']);

        $approved = Student::factory()->create([
            'name' => 'Asha',
            'status' => 'graduated',
            'course_id' => $course->id,
            'batch_id' => $batchA->id,
            'current_employer' => 'Taj Hotels',
            'job_title' => 'Sous Chef',
            'alumni_city' => 'Hyderabad',
            'alumni_country' => 'India',
            'alumni_status' => 'approved',
        ]);

        Student::factory()->create([
            'name' => 'PendingGrad',
            'status' => 'graduated',
            'batch_id' => $batchB->id,
            'alumni_country' => 'UAE',
            'alumni_status' => 'pending',
        ]);

        $token = $approved->createToken('test', ['alumni'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/alumni?country=India')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Asha')
            ->assertJsonPath('data.0.current_employer', 'Taj Hotels');
    }

    public function test_student_can_update_career_and_add_achievement_pending_approval(): void
    {
        $student = Student::factory()->create(['status' => 'graduated']);
        $token = $student->createToken('test', ['student'])->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/career', [
            'current_employer' => 'Oberoi',
            'job_title' => 'Chef de Partie',
            'alumni_city' => 'Mumbai',
            'alumni_country' => 'India',
        ])->assertOk()
            ->assertJsonPath('data.alumni_status', 'pending');

        $this->withToken($token)->postJson('/api/v1/me/achievements', [
            'title' => 'Best Young Chef 2026',
            'is_public' => true,
        ])->assertCreated()
            ->assertJsonPath('data.title', 'Best Young Chef 2026');

        $this->assertDatabaseHas('alumni_achievements', [
            'student_id' => $student->id,
            'title' => 'Best Young Chef 2026',
        ]);
    }

    public function test_admin_can_approve_and_reject_alumni(): void
    {
        Permission::findOrCreate('manage students', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('manage students');

        $alumnus = Student::factory()->create([
            'status' => 'graduated',
            'alumni_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post("/admin/alumni/{$alumnus->id}/approve")
            ->assertRedirect(route('admin.alumni.index'));

        $this->assertDatabaseHas('students', [
            'id' => $alumnus->id,
            'alumni_status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->post("/admin/alumni/{$alumnus->id}/reject")
            ->assertRedirect(route('admin.alumni.index'));

        $this->assertDatabaseHas('students', [
            'id' => $alumnus->id,
            'alumni_status' => 'rejected',
        ]);
    }
}
