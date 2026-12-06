<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OjtLogbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_create_ojt_log_upload_signoff_photo_and_staff_can_approve(): void
    {
        Storage::fake('r2');
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $student = Student::factory()->create();
        $studentToken = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staffToken = $staff->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $createRes = $this->withToken($studentToken)
            ->postJson('/api/v1/ojt/logs', [
                'hotel' => 'Taj Krishna',
                'department' => 'Front Office',
                'log_date' => '2026-12-06',
                'activities' => 'Handled check-in desk and VIP arrivals.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.hotel', 'Taj Krishna');

        $logId = (int) $createRes->json('data.id');

        $this->withToken($studentToken)
            ->post("/api/v1/ojt/logs/{$logId}/signoff-photo", [
                'photo' => UploadedFile::fake()->image('signoff.jpg'),
            ])
            ->assertOk()
            ->assertJsonPath('data.has_signoff_photo', true);

        $this->withToken($staffToken)
            ->postJson("/api/v1/staff/ojt/logs/{$logId}/approve")
            ->assertOk()
            ->assertJsonPath('data.is_approved', true);

        $this->withToken($studentToken)
            ->getJson('/api/v1/ojt/logs')
            ->assertOk()
            ->assertJsonPath('data.0.is_approved', true);
    }
}
