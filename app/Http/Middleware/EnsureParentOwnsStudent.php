<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Models\Attendance\ParentContact;
use App\Models\Student;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureParentOwnsStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Model|null $user */
        $user = $request->user();

        if (! $user instanceof ParentContact) {
            return $next($request);
        }

        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return ApiResponse::fail('PARENT_READ_ONLY', 'Parent accounts are read-only.', 403);
        }

        $studentId = $request->header('X-Student-Id');
        if (! is_string($studentId) || ! ctype_digit($studentId)) {
            return ApiResponse::fail('STUDENT_ACCESS_DENIED', 'Valid X-Student-Id header is required.', 403);
        }

        $studentIdInt = (int) $studentId;
        $phoneHash = $user->primary_phone_hash ?: ParentContact::phoneHash($user->primary_phone);
        $plainPhone = $user->primary_phone;
        $last10 = $plainPhone ? substr(preg_replace('/\D/', '', $plainPhone) ?? '', -10) : null;

        $ownsViaContact = $phoneHash !== null && ParentContact::query()
            ->where('student_id', $studentIdInt)
            ->where('is_active', true)
            ->where('primary_phone_hash', $phoneHash)
            ->exists();

        $ownsViaFatherMobile = $last10 !== null && strlen($last10) === 10 && Student::query()
            ->where('id', $studentIdInt)
            ->where(function ($query) use ($last10) {
                $query->where('father_mobile', $last10)
                    ->orWhere('father_mobile', 'LIKE', '%'.$last10);
            })
            ->exists();

        if (! $ownsViaContact && ! $ownsViaFatherMobile) {
            return ApiResponse::fail('STUDENT_ACCESS_DENIED', 'You do not have access to this student.', 403);
        }

        $student = Student::find($studentIdInt);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $request->attributes->set('parent_student', $student);

        return $next($request);
    }
}
