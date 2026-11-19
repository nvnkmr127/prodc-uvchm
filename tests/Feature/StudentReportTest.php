<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Batch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup permissions
        Permission::create(['name' => 'view backend']);
        Permission::create(['name' => 'manage reports']);

        $adminRole = Role::create(['name' => 'admin']);
        $adminRole->givePermissionTo(['view backend', 'manage reports']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_student_report_filters_by_mentor_and_displays_mentors()
    {
        $mentor1 = User::factory()->create(['name' => 'Dr. Jane Mentor', 'email' => 'jane.mentor@college.edu']);
        // Duplicate name user with different ID
        $mentor1Duplicate = User::factory()->create(['name' => 'Dr. Jane Mentor', 'email' => 'jane.mentor2@college.edu']);
        $mentor2 = User::factory()->create(['name' => 'Prof. John Mentor', 'email' => 'john.mentor@college.edu']);

        $course = Course::factory()->create();
        $batch = Batch::factory()->create(['course_id' => $course->id]);

        $student1 = Student::factory()->create([
            'name' => 'Alice Mentee',
            'mentor_id' => $mentor1->id,
            'batch_id' => $batch->id,
            'status' => 'active'
        ]);

        $student1b = Student::factory()->create([
            'name' => 'Dan Mentee',
            'mentor_id' => $mentor1Duplicate->id,
            'batch_id' => $batch->id,
            'status' => 'active'
        ]);

        $student2 = Student::factory()->create([
            'name' => 'Bob Mentee',
            'mentor_id' => $mentor2->id,
            'batch_id' => $batch->id,
            'status' => 'active'
        ]);

        $student3 = Student::factory()->create([
            'name' => 'Charlie Unassigned',
            'mentor_id' => null,
            'batch_id' => $batch->id,
            'status' => 'active'
        ]);

        // 1. Visit index - should show mentor dropdown with unique names and NO mentor emails
        $response = $this->actingAs($this->admin)->get(route('admin.reports.students.index'));
        $response->assertStatus(200);
        $response->assertSee('All Mentors');
        $response->assertSee('Dr. Jane Mentor');
        $response->assertSee('Prof. John Mentor');
        $response->assertSee('Customise Print');
        $response->assertSee('Alice Mentee');
        $response->assertSee('Bob Mentee');
        $response->assertSee('Charlie Unassigned');
        
        // Assert mentor email does NOT appear in report table
        $response->assertDontSee('jane.mentor@college.edu');
        $response->assertDontSee('john.mentor@college.edu');

        // Check dropdown has Dr. Jane Mentor exactly once
        $content = $response->getContent();
        $matches = [];
        preg_match_all('/>Dr\. Jane Mentor<\/option>/', $content, $matches);
        $this->assertCount(1, $matches[0], 'Dr. Jane Mentor should only appear once in dropdown.');

        // 2. Filter by mentor1 - matches students assigned to mentor1 or duplicate account
        $responseMentor1 = $this->actingAs($this->admin)->get(route('admin.reports.students.index', ['mentor_id' => $mentor1->id]));
        $responseMentor1->assertStatus(200);
        $responseMentor1->assertSee('Alice Mentee');
        $responseMentor1->assertSee('Dan Mentee');
        $responseMentor1->assertDontSee('Bob Mentee');
        $responseMentor1->assertDontSee('Charlie Unassigned');

        // 3. Filter by unassigned
        $responseUnassigned = $this->actingAs($this->admin)->get(route('admin.reports.students.index', ['mentor_id' => 'unassigned']));
        $responseUnassigned->assertStatus(200);
        $responseUnassigned->assertSee('Charlie Unassigned');
        $responseUnassigned->assertDontSee('Alice Mentee');
        $responseUnassigned->assertDontSee('Bob Mentee');

        // 4. Test default Excel (.xlsx) export
        $exportExcelResponse = $this->actingAs($this->admin)->get(route('admin.reports.students.export', [
            'mentor_id' => $mentor1->id,
            'format' => 'xlsx',
            'columns' => 'id,identification,mentor'
        ]));
        $exportExcelResponse->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', $exportExcelResponse->headers->get('content-type'));

        // 5. Test CSV export includes mentor name but not email
        $exportResponse = $this->actingAs($this->admin)->get(route('admin.reports.students.export', ['mentor_id' => $mentor1->id, 'format' => 'csv']));
        $exportResponse->assertStatus(200);
        $exportContent = $exportResponse->streamedContent();
        $this->assertStringContainsString('Mentor', $exportContent);
        $this->assertStringContainsString('Dr. Jane Mentor', $exportContent);
        $this->assertStringNotContainsString('jane.mentor@college.edu', $exportContent);
        $this->assertStringNotContainsString('Bob Mentee', $exportContent);
    }
}
