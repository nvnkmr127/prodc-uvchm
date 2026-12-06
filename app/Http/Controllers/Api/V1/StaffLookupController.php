<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AcademicYear;
use App\Models\AssetCategory;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseTerm;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\LeaveType;
use App\Models\SalaryComponent;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

class StaffLookupController extends Controller
{
    private const CACHE_TTL_SECONDS = 600;

    /**
     * @var array<string, list<string>>
     */
    private const TYPE_PERMISSIONS = [
        'courses' => [],
        'batches' => [],
        'subjects' => [],
        'terms' => [],
        'classrooms' => [],
        'time_slots' => [],
        'leave_types' => [],
        'academic_years' => [],
        'fee_categories' => ['manage financials'],
        'expense_categories' => ['manage financials'],
        'salary_components' => ['manage financials', 'manage hr', 'manage payroll'],
        'asset_categories' => ['manage inventory'],
        'roles' => ['view roles', 'manage roles'],
        'users' => ['view users', 'manage users'],
    ];

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rawTypes = $request->string('types')->trim()->toString();
        $requested = $rawTypes === ''
            ? array_keys(self::TYPE_PERMISSIONS)
            : array_values(array_filter(array_map('trim', explode(',', $rawTypes))));

        $data = [];
        foreach ($requested as $type) {
            if (! array_key_exists($type, self::TYPE_PERMISSIONS)) {
                continue;
            }

            $required = self::TYPE_PERMISSIONS[$type];
            if ($required !== [] && ! $user->hasAnyPermission($required)) {
                continue;
            }

            $data[$type] = Cache::remember(
                "staff_lookup:{$type}",
                self::CACHE_TTL_SECONDS,
                fn (): array => $this->loadType($type)
            );
        }

        return ApiResponse::ok($data);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadType(string $type): array
    {
        return match ($type) {
            'courses' => Course::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'batches' => Batch::query()->orderBy('name')->get(['id', 'name', 'course_id', 'academic_year_id', 'status'])->toArray(),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name', 'code'])->toArray(),
            'terms' => CourseTerm::query()->orderBy('sequence')->get(['id', 'course_id', 'name', 'type', 'sequence'])->toArray(),
            'classrooms' => Classroom::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'time_slots' => TimeSlot::query()->orderBy('start_time')->get(['id', 'start_time', 'end_time'])->toArray(),
            'fee_categories' => FeeCategory::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'leave_types' => LeaveType::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'salary_components' => SalaryComponent::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'expense_categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'asset_categories' => AssetCategory::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'users' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email'])->toArray(),
            'academic_years' => AcademicYear::query()->orderByDesc('start_date')->get(['id', 'name', 'is_current'])->toArray(),
            default => [],
        };
    }
}
