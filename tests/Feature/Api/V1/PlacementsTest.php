<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Course;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlacementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligibility_filter_apply_offer_upload_and_student_placement_status_sync(): void
    {
        Queue::fake();
        Storage::fake('r2');
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staffToken = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $course = Course::create(['name' => 'DHM', 'code' => 'DHM']);
        $eligibleStudent = Student::factory()->create(['course_id' => $course->id, 'status' => 'active']);
        $ineligibleStudent = Student::factory()->create(['course_id' => $course->id, 'status' => 'active']);

        StudentFee::create([
            'student_id' => $ineligibleStudent->id,
            'total_amount' => 10000,
            'paid_amount' => 0,
            'status' => 'unpaid',
        ]);

        $oppRes = $this->withToken($staffToken)
            ->postJson('/api/v1/staff/placements/opportunities', [
                'title' => 'Front Office Associate',
                'employer' => 'Taj Hotels',
                'country' => 'India',
                'type' => 'job',
                'eligibility' => ['zero_dues' => true, 'course_ids' => [$course->id]],
                'deadline' => now()->addDays(10)->toDateString(),
            ])
            ->assertCreated();

        $oppId = (int) $oppRes->json('data.id');
        Queue::assertPushed(SendPush::class);

        $tEligible = $eligibleStudent->createToken('Phone', ['student'])->plainTextToken;
        $tIneligible = $ineligibleStudent->createToken('Phone', ['student'])->plainTextToken;

        // Ineligible student cannot apply
        $this->withToken($tIneligible)
            ->postJson("/api/v1/opportunities/{$oppId}/apply")
            ->assertStatus(422);

        // Eligible student applies
        $appRes = $this->withToken($tEligible)
            ->postJson("/api/v1/opportunities/{$oppId}/apply")
            ->assertCreated()
            ->assertJsonPath('data.status', 'applied');

        $appId = (int) $appRes->json('data.id');

        // Staff marks placed with offer letter
        $this->withToken($staffToken)
            ->post("/api/v1/staff/placements/applications/{$appId}/status", [
                'status' => 'placed',
                'offer' => UploadedFile::fake()->create('offer.pdf', 50, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'placed');

        $eligibleStudent->refresh();
        $this->assertSame('Placed', $eligibleStudent->placement_status);

        $this->withToken($tEligible)
            ->getJson("/api/v1/applications/{$appId}/offer")
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_in']]);
    }
}
