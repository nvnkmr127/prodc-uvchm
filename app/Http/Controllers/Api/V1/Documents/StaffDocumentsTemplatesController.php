<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Http\Controllers\Admin\CertificateGeneratorController;
use App\Http\Controllers\Admin\CertificateReportController;
use App\Http\Controllers\Admin\CertificateTemplateController;
use App\Http\Controllers\Admin\IdCardController;
use App\Http\Controllers\Admin\IdCardTemplateController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Batch;
use App\Models\CertificateTemplate;
use App\Models\IdCardTemplate;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffDocumentsTemplatesController extends Controller
{
    public function certificateGeneratorForm(): JsonResponse
    {
        return ApiResponse::ok([
            'templates' => CertificateTemplate::orderBy('name')->get(['id', 'name']),
            'batches' => Batch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function certificateGeneratorBulkForm(): JsonResponse
    {
        return $this->certificateGeneratorForm();
    }

    public function generateCertificate(Request $request): mixed
    {
        return app(CertificateGeneratorController::class)->generate($request);
    }

    public function bulkGenerateCertificates(Request $request): mixed
    {
        return app(CertificateGeneratorController::class)->bulkGenerate($request);
    }

    public function certificateTemplates(): JsonResponse
    {
        return ApiResponse::ok(CertificateTemplate::orderBy('name')->get());
    }

    public function storeCertificateTemplate(Request $request): mixed
    {
        return app(CertificateTemplateController::class)->store($request);
    }

    public function showCertificateTemplate(CertificateTemplate $certificateTemplate): JsonResponse
    {
        return ApiResponse::ok($certificateTemplate);
    }

    public function updateCertificateTemplate(Request $request, CertificateTemplate $certificateTemplate): mixed
    {
        return app(CertificateTemplateController::class)->update($request, $certificateTemplate);
    }

    public function destroyCertificateTemplate(CertificateTemplate $certificateTemplate): mixed
    {
        return app(CertificateTemplateController::class)->destroy($certificateTemplate);
    }

    public function idCardGenerator(Request $request): mixed
    {
        return app(IdCardController::class)->show($request);
    }

    public function idCardTemplates(): JsonResponse
    {
        return ApiResponse::ok(IdCardTemplate::orderBy('name')->get());
    }

    public function storeIdCardTemplate(Request $request): mixed
    {
        return app(IdCardTemplateController::class)->store($request);
    }

    public function showIdCardTemplate(IdCardTemplate $idCardTemplate): JsonResponse
    {
        return ApiResponse::ok($idCardTemplate);
    }

    public function updateIdCardTemplate(Request $request, IdCardTemplate $idCardTemplate): mixed
    {
        return app(IdCardTemplateController::class)->update($request, $idCardTemplate);
    }

    public function destroyIdCardTemplate(IdCardTemplate $idCardTemplate): mixed
    {
        return app(IdCardTemplateController::class)->destroy($idCardTemplate);
    }

    public function certificateReports(Request $request): mixed
    {
        return app(CertificateReportController::class)->index($request);
    }

    public function updateCertificateReportStatus(Request $request, Student $student): mixed
    {
        return app(CertificateReportController::class)->updateStatus($request, $student);
    }
}
