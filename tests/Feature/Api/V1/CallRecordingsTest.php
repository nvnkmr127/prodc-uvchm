<?php

namespace Tests\Feature\Api\V1;

use App\Models\CallLog;
use App\Models\CallRecording;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CallRecordingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_is_blocked_until_setting_enabled_and_works_when_enabled(): void
    {
        Storage::fake('r2');
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $listenPerm = Permission::firstOrCreate(['name' => 'listen call recordings', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staffToken = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $other = User::factory()->create(['status' => 'active']);
        $other->assignRole('staff');
        $otherToken = $other->createToken('StaffApp', ['staff'])->plainTextToken;

        $supervisor = User::factory()->create(['status' => 'active']);
        $supervisor->assignRole('staff');
        $supervisor->givePermissionTo($listenPerm);
        $supervisorToken = $supervisor->createToken('StaffApp', ['staff'])->plainTextToken;

        $call = CallLog::create([
            'user_id' => $staff->id,
            'phone_hash' => hash('sha256', '76543210'),
            'phone_last4' => '3210',
            'external_ref' => 'c1@1000',
            'direction' => 'outgoing',
            'started_at' => now(),
            'duration_seconds' => 30,
        ]);

        // Disabled by default (Decision #9)
        $this->withToken($staffToken)
            ->post('/api/v1/staff/calls/recordings', [
                'recording' => UploadedFile::fake()->create('call_c1@1000__voice.m4a', 100, 'audio/mp4'),
            ])
            ->assertStatus(422);

        Setting::set('call_recording_upload_enabled', '1');

        // Upload succeeds for matching ERP call
        $this->withToken($staffToken)
            ->post('/api/v1/staff/calls/recordings', [
                'recording' => UploadedFile::fake()->create('call_c1@1000__voice.m4a', 100, 'audio/mp4'),
                'duration_seconds' => 30,
            ])
            ->assertCreated();

        $this->assertSame(1, CallRecording::count());

        // Other staff without permission gets 403
        $this->withToken($otherToken)
            ->getJson("/api/v1/staff/calls/{$call->id}/recording")
            ->assertForbidden();

        // Supervisor with `listen call recordings` can play and playback is logged
        $this->withToken($supervisorToken)
            ->getJson("/api/v1/staff/calls/{$call->id}/recording")
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_in']]);

        $this->assertGreaterThanOrEqual(1, Activity::where('log_name', 'call_recordings')->count());

        // Expired recording purge
        CallRecording::firstOrFail()->update(['delete_after' => now()->subDay()]);
        $this->artisan('calls:purge-recordings')->assertSuccessful();
        $this->assertSame(0, CallRecording::count());
    }
}
