<?php

namespace App\Http\Controllers\Api\V1\Fees;

use App\Http\Controllers\Admin\FeeCategoryAnalysisController;
use App\Http\Controllers\Admin\FeeCategoryController;
use App\Http\Controllers\Admin\FeeStructureController;
use App\Http\Controllers\Admin\StudentFeeController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\StudentFee;
use App\Services\Fees\StaffFeesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffFeeStructureController extends Controller
{
    public function __construct(
        private readonly StaffFeesService $fees,
    ) {}

    public function categories(Request $request): JsonResponse
    {
        $paginator = $this->fees->listFeeCategories($request->integer('per_page', 25));

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function storeCategory(Request $request): mixed
    {
        return app(FeeCategoryController::class)->store($request);
    }

    public function showCategory(FeeCategory $feeCategory): JsonResponse
    {
        return ApiResponse::ok($feeCategory);
    }

    public function updateCategory(Request $request, FeeCategory $feeCategory): mixed
    {
        return app(FeeCategoryController::class)->update($request, $feeCategory);
    }

    public function destroyCategory(FeeCategory $feeCategory): mixed
    {
        return app(FeeCategoryController::class)->destroy($feeCategory);
    }

    public function structures(Request $request): JsonResponse
    {
        $paginator = $this->fees->listFeeStructures($request->integer('per_page', 25));

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function storeStructure(Request $request): mixed
    {
        return app(FeeStructureController::class)->store($request);
    }

    public function showStructure(FeeStructure $feeStructure): JsonResponse
    {
        return ApiResponse::ok($feeStructure);
    }

    public function updateStructure(Request $request, FeeStructure $feeStructure): mixed
    {
        return app(FeeStructureController::class)->update($request, $feeStructure);
    }

    public function destroyStructure(FeeStructure $feeStructure): mixed
    {
        return app(FeeStructureController::class)->destroy($feeStructure);
    }

    public function studentFees(Request $request): JsonResponse
    {
        $paginator = $this->fees->listStudentFees(
            $request->filled('student_id') ? $request->integer('student_id') : null,
            $request->filled('status') ? $request->string('status')->trim()->toString() : null,
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function storeStudentFee(Request $request): mixed
    {
        return app(StudentFeeController::class)->store($request);
    }

    public function showStudentFee(StudentFee $studentFee): JsonResponse
    {
        return ApiResponse::ok($studentFee->load(['student:id,name,enrollment_number', 'feeCategory:id,name']));
    }

    public function updateStudentFee(Request $request, StudentFee $studentFee): mixed
    {
        return app(StudentFeeController::class)->update($request, $studentFee);
    }

    public function destroyStudentFee(StudentFee $studentFee): mixed
    {
        return app(StudentFeeController::class)->destroy($studentFee);
    }

    public function generateForBatch(Request $request): mixed
    {
        return app(StudentFeeController::class)->generateForBatch($request);
    }

    public function analysisIndex(Request $request): mixed
    {
        return app(FeeCategoryAnalysisController::class)->index($request);
    }

    public function criticalDefaulters(Request $request): mixed
    {
        return app(FeeCategoryAnalysisController::class)->criticalDefaulters($request);
    }

    public function analysisExport(Request $request, string $type): mixed
    {
        return app(FeeCategoryAnalysisController::class)->export($request, $type);
    }

    public function recoveryTracking(Request $request): mixed
    {
        return app(FeeCategoryAnalysisController::class)->recoveryTracking($request);
    }

    public function analysisShow(Request $request, FeeCategory $feeCategory): mixed
    {
        return app(FeeCategoryAnalysisController::class)->show($request, $feeCategory);
    }

    public function pendingStudents(Request $request, FeeCategory $feeCategory): mixed
    {
        return app(FeeCategoryAnalysisController::class)->pendingStudents($feeCategory, $request);
    }
}
