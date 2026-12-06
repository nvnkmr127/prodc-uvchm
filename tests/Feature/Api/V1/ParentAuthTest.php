<?php

namespace Tests\Feature\Api\V1;

use App\Models\Attendance\ParentContact;
use App\Models\Student;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ParentAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        OtpService::clearTestingCodes();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    }

    public function test_parent_login_sibling_switch_and_access_control(): void
    {
        $child1 = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026101',
            'father_mobile' => '9876543210',
        ]);
        $child2 = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026102',
            'father_mobile' => '9876543210',
        ]);
        $otherChild = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026103',
            'father_mobile' => '9111111111',
        ]);

        $this->postJson('/api/v1/auth/parent/request-otp', [
            'mobile' => '9876543210',
        ])->assertStatus(200)->assertJson(['success' => true, 'data' => ['sent' => true]]);

        $phoneHash = (string) ParentContact::phoneHash('9876543210');
        $code = (string) OtpService::lastCodeFor("parent:{$phoneHash}", 'parent_login');

        $verify = $this->postJson('/api/v1/auth/parent/verify-otp', [
            'mobile' => '9876543210',
            'otp' => $code,
        ])->assertStatus(200)
            ->assertJsonCount(2, 'data.children');

        $token = $verify->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/parent/children')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Sibling switch: child 1
        $this->withToken($token)
            ->withHeader('X-Student-Id', (string) $child1->id)
            ->getJson('/api/v1/parent/me')
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $child1->id]]);

        // Sibling switch: child 2
        $this->withToken($token)
            ->withHeader('X-Student-Id', (string) $child2->id)
            ->getJson('/api/v1/parent/me')
            ->assertStatus(200)
            ->assertJson(['data' => ['id' => $child2->id]]);

        // Another parent's child -> 403
        $this->withToken($token)
            ->withHeader('X-Student-Id', (string) $otherChild->id)
            ->getJson('/api/v1/parent/me')
            ->assertStatus(403)
            ->assertJson(['error' => ['code' => 'STUDENT_ACCESS_DENIED']]);

        // Write endpoint -> 403
        Route::middleware(['api', 'auth:sanctum', 'abilities:parent', 'parent.student'])
            ->post('/api/v1/_test/parent-write', fn () => response()->json(['ok' => true]));

        $this->withToken($token)
            ->withHeader('X-Student-Id', (string) $child1->id)
            ->postJson('/api/v1/_test/parent-write')
            ->assertStatus(403)
            ->assertJson(['error' => ['code' => 'PARENT_READ_ONLY']]);

        // Student-only endpoint with parent token -> 403
        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertStatus(403);
    }

    public function test_backfill_command_populates_missing_primary_phone_hash(): void
    {
        $student = Student::factory()->create();
        $contact = ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'primary',
            'contact_name' => 'Parent Name',
            'relationship' => 'father',
            'primary_phone' => '9876500000',
            'is_active' => true,
        ]);

        DB::table('parent_contacts')->where('id', $contact->id)->update(['primary_phone_hash' => null]);

        $this->artisan('parents:backfill-phone-hashes')->assertSuccessful();

        $contact->refresh();
        $this->assertSame(ParentContact::phoneHash('9876500000'), $contact->primary_phone_hash);
    }
}
