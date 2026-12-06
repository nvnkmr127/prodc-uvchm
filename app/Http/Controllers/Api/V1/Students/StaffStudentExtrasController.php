<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Admin\DropoutController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\StudentPortalLogsController;
use App\Http\Controllers\Admin\StudentRequestController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\ImportLog;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffStudentExtrasController extends Controller
{
    public function alumni(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, $request->integer('per_page', 25)));
        $query = Student::query()
            ->where('status', 'graduated')
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->trim()->toString().'%';
            $query->where('name', 'like', $term);
        }

        $paginator = $query->paginate($perPage);

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function confirmDropout(Student $student): JsonResponse
    {
        return ApiResponse::ok([
            'student' => $student->only(['id', 'name', 'enrollment_number', 'status']),
        ]);
    }

    public function processDropout(Request $request, Student $student): mixed
    {
        return app(DropoutController::class)->processDropout($request, $student);
    }

    public function portalLogs(Request $request): mixed
    {
        return app(StudentPortalLogsController::class)->index($request);
    }

    public function portalLogsDashboard(): mixed
    {
        return app(StudentPortalLogsController::class)->dashboard();
    }

    public function portalLogsStats(Request $request): mixed
    {
        return app(StudentPortalLogsController::class)->getStats($request);
    }

    public function portalLogsExport(Request $request): mixed
    {
        return app(StudentPortalLogsController::class)->export($request);
    }

    public function portalLogsShow(int $id): mixed
    {
        return app(StudentPortalLogsController::class)->show($id);
    }

    public function studentRequests(Request $request): mixed
    {
        return app(StudentRequestController::class)->index($request);
    }

    public function studentRequestAction(Request $request, int $id): mixed
    {
        return app(StudentRequestController::class)->action($request, $id);
    }

    public function studentRequestPreview(int $id): mixed
    {
        return app(StudentRequestController::class)->preview($id);
    }

    public function importStudents(Request $request): mixed
    {
        return app(StudentImportController::class)->store($request);
    }

    public function importLogs(): mixed
    {
        return ApiResponse::ok(ImportLog::latest('id')->limit(50)->get());
    }

    public function showImportLog(ImportLog $importLog): JsonResponse
    {
        return ApiResponse::ok($importLog);
    }

    public function exportImportLog(ImportLog $importLog): mixed
    {
        return app(StudentImportController::class)->exportImportLog($importLog);
    }

    public function downloadImportSample(): mixed
    {
        return app(StudentImportController::class)->downloadSample();
    }
}
