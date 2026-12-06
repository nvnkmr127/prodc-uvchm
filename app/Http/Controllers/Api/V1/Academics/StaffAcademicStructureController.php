<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\BatchController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\CourseStructureController;
use App\Http\Controllers\Admin\CourseSubjectController;
use App\Http\Controllers\Admin\FacultySubjectController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseTerm;
use App\Models\PracticalGroup;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academics\StaffAcademicsAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffAcademicStructureController extends Controller
{
    public function __construct(
        private readonly StaffAcademicsAdminService $academics,
    ) {}

    public function academicYears(Request $request): JsonResponse
    {
        $p = $this->academics->listAcademicYears($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeAcademicYear(Request $request): mixed
    {
        return app(AcademicYearController::class)->store($request);
    }

    public function showAcademicYear(AcademicYear $academicYear): JsonResponse
    {
        return ApiResponse::ok($academicYear);
    }

    public function updateAcademicYear(Request $request, AcademicYear $academicYear): mixed
    {
        return app(AcademicYearController::class)->update($request, $academicYear);
    }

    public function destroyAcademicYear(AcademicYear $academicYear): mixed
    {
        return app(AcademicYearController::class)->destroy($academicYear);
    }

    public function switchAcademicYear(Request $request): mixed
    {
        return app(AcademicYearController::class)->switch($request);
    }

    public function setCurrentAcademicYear(Request $request, AcademicYear $academicYear): mixed
    {
        return app(AcademicYearController::class)->setCurrent($request, $academicYear);
    }

    public function courses(Request $request): JsonResponse
    {
        $p = $this->academics->listCourses($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'enrollment_prefix' => ['nullable', 'string', 'max:20'],
            'duration_in_years' => ['nullable', 'integer', 'min:1'],
            'duration_months' => ['nullable', 'integer', 'min:1'],
            'max_batch_size' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
        ]);

        return ApiResponse::ok(Course::create($validated), [], 201);
    }

    public function showCourse(Course $course): JsonResponse
    {
        return ApiResponse::ok($course->load(['terms', 'subjects', 'batches']));
    }

    public function updateCourse(Request $request, Course $course): mixed
    {
        return app(CourseController::class)->update($request, $course);
    }

    public function destroyCourse(Course $course): mixed
    {
        return app(CourseController::class)->destroy($course);
    }

    public function courseStructure(Course $course): JsonResponse
    {
        return ApiResponse::ok($course->terms()->get());
    }

    public function storeCourseTerm(Request $request, Course $course): mixed
    {
        return app(CourseStructureController::class)->store($request, $course);
    }

    public function destroyCourseTerm(CourseTerm $term): mixed
    {
        return app(CourseStructureController::class)->destroy($term);
    }

    public function updateCourseSubjects(Request $request, Course $course): mixed
    {
        return app(CourseSubjectController::class)->update($request, $course);
    }

    public function courseTerms(Course $course): JsonResponse
    {
        return ApiResponse::ok($course->terms()->get());
    }

    public function labPrerequisites(Course $course): JsonResponse
    {
        return ApiResponse::ok($course->subjects()->where('requires_lab', true)->get(['subjects.id', 'subjects.name', 'subjects.code']));
    }

    public function batches(Request $request): JsonResponse
    {
        $p = $this->academics->listBatches(
            $request->filled('course_id') ? $request->integer('course_id') : null,
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        return ApiResponse::ok(Batch::create($validated), [], 201);
    }

    public function showBatch(Batch $batch): JsonResponse
    {
        return ApiResponse::ok($batch->load('course:id,name'));
    }

    public function updateBatch(Request $request, Batch $batch): mixed
    {
        return app(BatchController::class)->update($request, $batch);
    }

    public function destroyBatch(Batch $batch): mixed
    {
        return app(BatchController::class)->destroy($batch);
    }

    public function graduateBatch(Batch $batch): mixed
    {
        return app(BatchController::class)->graduate($batch);
    }

    public function manageBatchStudents(Batch $batch): mixed
    {
        return app(BatchController::class)->manageStudents($batch);
    }

    public function syncBatchStudents(Request $request, Batch $batch): mixed
    {
        return app(BatchController::class)->syncStudents($request, $batch);
    }

    public function toggleBatchInternship(Batch $batch): mixed
    {
        return app(BatchController::class)->toggleInternship($batch);
    }

    public function batchPracticalGroups(Batch $batch): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::where('batch_id', $batch->id)->get());
    }

    public function adminBatches(): JsonResponse
    {
        return ApiResponse::ok(Batch::query()->orderBy('name')->get(['id', 'name', 'course_id']));
    }

    public function subjects(Request $request): JsonResponse
    {
        $p = $this->academics->listSubjects($request->integer('per_page', 25));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeSubject(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'requires_lab' => ['nullable', 'boolean'],
        ]);

        return ApiResponse::ok(Subject::create($validated), [], 201);
    }

    public function showSubject(Subject $subject): JsonResponse
    {
        return ApiResponse::ok($subject);
    }

    public function updateSubject(Request $request, Subject $subject): mixed
    {
        return app(SubjectController::class)->update($request, $subject);
    }

    public function destroySubject(Subject $subject): mixed
    {
        return app(SubjectController::class)->destroy($subject);
    }

    public function assignSubjectFaculty(Request $request, Subject $subject): mixed
    {
        return app(SubjectController::class)->assignFaculty($request, $subject);
    }

    public function subjectFacultyData(Subject $subject): mixed
    {
        return app(SubjectController::class)->getFacultyData($subject);
    }

    public function removeSubjectFaculty(Request $request, Subject $subject): mixed
    {
        return app(SubjectController::class)->removeFaculty($request, $subject);
    }

    public function updateFacultySubjects(Request $request, User $user): mixed
    {
        return app(FacultySubjectController::class)->update($request, $user);
    }
}
