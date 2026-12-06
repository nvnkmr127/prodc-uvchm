<?php

namespace Tests\Feature\Admin;

use App\Models\LearningCourse;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LearningAdminWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_course_module_encrypted_textbook_lesson_and_publish(): void
    {
        Storage::fake('r2');
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super-admin');

        $this->actingAs($admin)
            ->post(route('admin.learning.courses.store'), [
                'title' => 'Housekeeping Mastery',
                'price' => 1499,
                'validity_days' => 365,
            ])
            ->assertRedirect();

        $course = LearningCourse::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.learning.modules.store', $course), ['title' => 'Module 1'])
            ->assertRedirect();

        $module = LearningModule::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.learning.lessons.store', $module), [
                'title' => 'Room Inspection Guide',
                'type' => 'textbook',
                'is_free_preview' => 1,
                'file' => UploadedFile::fake()->create('guide.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $lesson = LearningLesson::firstOrFail();
        $this->assertSame('ready', $lesson->packaging_status);
        $this->assertTrue($lesson->is_free_preview);
        Storage::disk('r2')->assertExists("{$lesson->r2_prefix}/book.enc");

        $this->actingAs($admin)
            ->post(route('admin.learning.courses.publish', $course))
            ->assertRedirect();

        $this->assertTrue($course->fresh()?->is_published);
    }
}
