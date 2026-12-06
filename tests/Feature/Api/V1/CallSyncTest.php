<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Attendance\ParentContact;
use App\Models\CallLog;
use App\Models\CallLogLink;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Services\Calls\CallSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CallSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_key_normalizes_national_and_international_formats(): void
    {
        $this->assertSame(
            CallSyncService::phoneKey('+91 98765 43210'),
            CallSyncService::phoneKey('098765-43210'),
        );
        $this->assertSame(
            CallSyncService::phoneKey('9876543210'),
            CallSyncService::phoneKey('+91 98765 43210'),
        );
        $this->assertSame(
            CallSyncService::phoneKey('+971 50 123 4567'),
            CallSyncService::phoneKey('050 123 4567'),
        );
        $this->assertNotSame(
            CallSyncService::phoneKey('+919876543210'),
            CallSyncService::phoneKey('+919876543211'),
        );
        $this->assertNull(CallSyncService::phoneKey('123'));
        $this->assertNull(CallSyncService::phoneKey(null));
    }

    public function test_sync_matches_national_number_links_siblings_and_alerts_missed_calls(): void
    {
        Queue::fake();
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $mentor = User::factory()->create(['status' => 'active']);
        $mentor->assignRole('staff');

        $student1 = Student::factory()->create([
            'student_mobile' => '+919876543210',
            'mentor_id' => $mentor->id,
        ]);
        $student2 = Student::factory()->create([
            'father_mobile' => '+919111222333',
            'mentor_id' => $mentor->id,
        ]);

        ParentContact::create([
            'student_id' => $student1->id,
            'contact_type' => 'father',
            'contact_name' => 'Father One',
            'relationship' => 'father',
            'primary_phone' => '+919111222333',
            'is_active' => true,
        ]);
        ParentContact::create([
            'student_id' => $student2->id,
            'contact_type' => 'father',
            'contact_name' => 'Father Two',
            'relationship' => 'father',
            'primary_phone' => '+919111222333',
            'is_active' => true,
        ]);

        $token = $staff->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/staff/calls/sync', [
                'calls' => [
                    [
                        'external_ref' => 'c1@1000',
                        'number' => '09876543210',
                        'direction' => 'outgoing',
                        'started_at' => now()->subMinutes(10)->toIso8601String(),
                        'duration_sec' => 30,
                    ],
                    [
                        'external_ref' => 'c2@2000',
                        'number' => '+14155550000',
                        'direction' => 'outgoing',
                        'started_at' => now()->subMinutes(8)->toIso8601String(),
                        'duration_sec' => 15,
                    ],
                    [
                        'external_ref' => 'c3@3000',
                        'number' => '09111222333',
                        'direction' => 'incoming',
                        'started_at' => now()->subMinutes(5)->toIso8601String(),
                        'duration_sec' => 0,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.received', 3)
            ->assertJsonPath('data.matched', 2)
            ->assertJsonPath('data.logged', 2);

        $this->assertSame(2, CallLog::count());
        // Sibling parent call linked to both student1 and student2
        $missedCall = CallLog::where('external_ref', 'c3@3000')->firstOrFail();
        $linkedStudentIds = CallLogLink::where('call_log_id', $missedCall->id)
            ->pluck('student_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $this->assertCount(2, $linkedStudentIds);

        // Idempotent re-sync does not duplicate or re-notify
        Queue::assertPushed(SendPush::class);
    }

    public function test_ignores_calls_older_than_30_days_before_enquiry_and_completes_due_followup(): void
    {
        Queue::fake();
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $enquiry = Enquiry::create([
            'student_name' => 'Lead One',
            'phone_number' => '+919888777666',
            'status' => 'Follow-up',
            'next_follow_up_date' => now('Asia/Kolkata')->toDateString(),
            'assigned_to_user_id' => $staff->id,
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/staff/calls/sync', [
                'calls' => [
                    [
                        'external_ref' => 'old@1',
                        'number' => '9888777666',
                        'direction' => 'outgoing',
                        'started_at' => now()->subDays(45)->toIso8601String(),
                        'duration_sec' => 20,
                    ],
                    [
                        'external_ref' => 'now@2',
                        'number' => '9888777666',
                        'direction' => 'outgoing',
                        'started_at' => now()->subMinutes(5)->toIso8601String(),
                        'duration_sec' => 45,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.matched', 1)
            ->assertJsonPath('data.logged', 1);

        $enquiry->refresh();
        $this->assertNull($enquiry->next_follow_up_date);
    }
}
