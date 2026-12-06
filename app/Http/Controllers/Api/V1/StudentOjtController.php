<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOjtLogRequest;
use App\Http\Requests\Api\V1\UploadOjtSignoffPhotoRequest;
use App\Http\Responses\ApiResponse;
use App\Models\OjtLogbook;
use App\Models\Student;
use App\Services\OjtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class StudentOjtController extends Controller
{
    public function __construct(
        private readonly OjtService $ojt,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        return ApiResponse::ok($this->ojt->listForStudent($student));
    }

    public function store(StoreOjtLogRequest $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $log = $this->ojt->createLog($student, $request->validated());

        return ApiResponse::ok($this->ojt->formatLog($log), [], 201);
    }

    public function uploadSignoffPhoto(UploadOjtSignoffPhotoRequest $request, OjtLogbook $log): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        if ((int) $log->student_id !== (int) $student->id) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        /** @var UploadedFile $file */
        $file = $request->file('photo');
        $updated = $this->ojt->uploadSignoffPhoto($log, $file);

        return ApiResponse::ok($this->ojt->formatLog($updated));
    }
}
