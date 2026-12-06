<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Http\Controllers\Admin\LabAllocationController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Batch;
use App\Models\PracticalGroup;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffLabAllocationController extends Controller
{
    public function index(Request $request): mixed
    {
        return app(LabAllocationController::class)->index($request);
    }

    public function automate(Request $request): mixed
    {
        return app(LabAllocationController::class)->automate($request);
    }

    public function generateExcel(Batch $batch): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::where('batch_id', $batch->id)->with('students:id,name,enrollment_number')->get());
    }

    public function addStudentToGroup(Request $request, PracticalGroup $group): mixed
    {
        return app(LabAllocationController::class)->addStudentToGroup($request, $group);
    }

    public function manageGroup(PracticalGroup $group): mixed
    {
        return app(LabAllocationController::class)->manageGroup($group);
    }

    public function removeStudentFromGroup(PracticalGroup $group, Student $student): mixed
    {
        return app(LabAllocationController::class)->removeStudentFromGroup($group, $student);
    }

    public function generateAllBatchesPDF(): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::with('batch:id,name')->get());
    }

    public function generateAllBatchesStudentsPDF(): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::with(['batch:id,name', 'students:id,name,enrollment_number'])->get());
    }

    public function generateStudentsPDF(Batch $batch): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::where('batch_id', $batch->id)->with('students:id,name,enrollment_number')->get());
    }

    public function generatePDF(Batch $batch): JsonResponse
    {
        return ApiResponse::ok(PracticalGroup::where('batch_id', $batch->id)->get());
    }
}
