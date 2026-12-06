<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseTerm;
use App\Models\Mark;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SyllabusItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentAcademicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_fetch_syllabus_with_progress_and_marks_summary(): void
    {
        $course = Course::create(['name' => 'Diploma in Hotel Management', 'code' => 'DHM']);
        $term = CourseTerm::create(['course_id' => $course->id, 'name' => 'Term 1', 'type' => 'Academic', 'sequence' => 1]);
        $subject = Subject::create(['name' => 'Food Production', 'code' => 'FP101', 'requires_lab' => true]);
        $course->subjects()->attach($subject->id);

        $batch = Batch::create(['name' => 'DHM 2026', 'course_id' => $course->id]);
        $student = Student::factory()->create(['batch_id' => $batch->id, 'course_id' => $course->id]);

        SyllabusItem::create([
            'course_id' => $course->id,
            'course_term_id' => $term->id,
            'subject_id' => $subject->id,
            'unit_number' => 1,
            'title' => 'Stocks & Sauces',
            'is_practical' => false,
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        SyllabusItem::create([
            'course_id' => $course->id,
            'course_term_id' => $term->id,
            'subject_id' => $subject->id,
            'unit_number' => 2,
            'title' => 'Knife Skills Lab',
            'is_practical' => true,
            'is_completed' => false,
        ]);

        Mark::create([
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'course_term_id' => $term->id,
            'assessment_type' => 'theory',
            'exam_name' => 'Internal 1',
            'marks_obtained' => 18,
            'max_marks' => 20,
        ]);

        $token = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/syllabus')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_units', 2)
            ->assertJsonPath('data.summary.completed_units', 1)
            ->assertJsonPath('data.summary.progress_percent', 50)
            ->assertJsonPath('data.subjects.0.marks_summary.theory.percentage', 90);
    }

    public function test_student_can_fetch_internal_marks_and_faculty_directory(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $subject = Subject::create(['name' => 'Front Office', 'code' => 'FO101', 'requires_lab' => false]);
        $faculty = User::factory()->create([
            'name' => 'Chef Ramesh',
            'department' => 'Front Office',
            'status' => 'active',
            'is_available' => true,
        ]);
        $faculty->assignRole('staff');
        $faculty->subjects()->attach($subject->id);

        $student = Student::factory()->create();

        Mark::create([
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'assessment_type' => 'practical',
            'exam_name' => 'Practical Viva',
            'marks_obtained' => 45,
            'max_marks' => 50,
        ]);

        $token = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/marks')
            ->assertOk()
            ->assertJsonPath('data.summary.practical.percentage', 90)
            ->assertJsonPath('data.records.0.exam_name', 'Practical Viva');

        $this->withToken($token)->getJson('/api/v1/faculty?department=Front+Office')
            ->assertOk()
            ->assertJsonPath('data.faculty.0.name', 'Chef Ramesh')
            ->assertJsonPath('data.faculty.0.subjects.0.name', 'Front Office');
    }

    public function test_staff_can_add_syllabus_item_mark_and_toggle_completion(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');

        $course = Course::create(['name' => 'Craft Course', 'code' => 'CC']);
        $subject = Subject::create(['name' => 'Bakery', 'code' => 'BK101', 'requires_lab' => true]);
        $student = Student::factory()->create(['course_id' => $course->id]);

        Sanctum::actingAs($staff, ['staff']);

        $syllabusRes = $this->postJson('/api/v1/staff/syllabus', [
            'course_id' => $course->id,
            'subject_id' => $subject->id,
            'unit_number' => 1,
            'title' => 'Artisan Breads',
            'is_practical' => true,
        ])->assertCreated();

        $itemId = $syllabusRes->json('data.id');

        $this->patchJson("/api/v1/staff/syllabus/{$itemId}/complete", ['is_completed' => true])
            ->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->postJson('/api/v1/staff/marks', [
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'assessment_type' => 'practical',
            'exam_name' => 'Lab Test 1',
            'marks_obtained' => 24,
            'max_marks' => 25,
        ])->assertCreated()
            ->assertJsonPath('data.exam_name', 'Lab Test 1');
    }
}
