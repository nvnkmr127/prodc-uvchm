<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class StaffAccessControlController extends Controller
{
    public function permissionManagement(): JsonResponse
    {
        return ApiResponse::ok([
            'roles' => Role::with('permissions:id,name')->orderBy('name')->get(),
            'permissions' => Permission::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function permissions(): JsonResponse
    {
        return ApiResponse::ok(Permission::orderBy('name')->get(['id', 'name', 'guard_name']));
    }

    public function storePermission(Request $request): mixed
    {
        return app(PermissionController::class)->store($request);
    }

    public function showPermission(Permission $permission): JsonResponse
    {
        return ApiResponse::ok($permission);
    }

    public function updatePermission(Request $request, Permission $permission): mixed
    {
        return app(PermissionController::class)->update($request, $permission);
    }

    public function destroyPermission(Permission $permission): mixed
    {
        return app(PermissionController::class)->destroy($permission);
    }

    public function permissionsAnalytics(): mixed
    {
        return app(PermissionController::class)->analytics();
    }

    public function syncPermissions(Request $request): mixed
    {
        return app(PermissionController::class)->sync($request);
    }

    public function roles(): JsonResponse
    {
        return ApiResponse::ok(Role::with('permissions:id,name')->orderBy('name')->get());
    }

    public function storeRole(Request $request): mixed
    {
        return app(RoleController::class)->store($request);
    }

    public function showRole(Role $role): JsonResponse
    {
        return ApiResponse::ok($role->load('permissions:id,name'));
    }

    public function updateRole(Request $request, Role $role): mixed
    {
        return app(RoleController::class)->update($request, $role);
    }

    public function destroyRole(int $role): mixed
    {
        return app(RoleController::class)->destroy($role);
    }

    public function users(Request $request): JsonResponse
    {
        $p = User::with('roles:id,name')
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->string('search')->trim()->toString().'%'))
            ->orderBy('name')
            ->paginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeUser(Request $request): mixed
    {
        return app(UserController::class)->store($request);
    }

    public function showUser(User $user): JsonResponse
    {
        return ApiResponse::ok($user->load('roles:id,name'));
    }

    public function updateUser(Request $request, User $user): mixed
    {
        return app(UserController::class)->update($request, $user);
    }

    public function destroyUser(User $user): mixed
    {
        return app(UserController::class)->destroy($user);
    }

    public function bulkActionsUsers(Request $request): mixed
    {
        return app(UserController::class)->bulkActions($request);
    }

    public function bulkDestroyUsers(Request $request): mixed
    {
        return app(UserController::class)->bulkDestroy($request);
    }

    public function exportUsers(Request $request): mixed
    {
        return app(UserController::class)->export($request);
    }

    public function updateUserStatus(Request $request, User $user): mixed
    {
        return app(UserController::class)->updateStatus($request, $user);
    }
}
