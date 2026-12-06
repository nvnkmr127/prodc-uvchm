<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\StudentCertificate;
use App\Services\Learning\CertificateService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentCertificateController extends Controller
{
    public function __construct(
        private readonly CertificateService $certificates,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        $rows = StudentCertificate::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->with('course:id,title')
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn (StudentCertificate $cert) => [
                'id' => $cert->id,
                'course_id' => $cert->course_id,
                'course_title' => $cert->course?->title,
                'kind' => $cert->kind,
                'verify_code' => $cert->verify_code,
                'verify_url' => url("/verify/{$cert->verify_code}"),
                'issued_at' => $cert->issued_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return ApiResponse::ok($rows);
    }

    public function url(Request $request, StudentCertificate $certificate): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner
            || $certificate->owner_type !== $owner->getMorphClass()
            || (int) $certificate->owner_id !== (int) $owner->getKey()
        ) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $url = $this->certificates->signedUrl($certificate);
        if (! $url) {
            return ApiResponse::fail('NOT_FOUND', 'Certificate PDF not found.', 404);
        }

        return ApiResponse::ok(['url' => $url, 'expires_in' => 60]);
    }
}
