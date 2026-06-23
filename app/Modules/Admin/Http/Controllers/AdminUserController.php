<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Requests\CreateAdminUserRequest;
use App\Modules\Admin\Http\Requests\UpdateAdminUserRequest;
use App\Modules\Admin\Http\Resources\AdminUserResource;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Services\AdminService;
use App\Modules\Admin\Services\RoleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AdminService $adminService,
        protected RoleService  $roleService
    ) {
    }

    /**
     * List all admin users with optional filters.
     * Requires: super_admin only (AdminUserPolicy::viewAny).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AdminUser::class);

        $paginator = $this->adminService->listAdminUsers(
            $request->only(['status', 'search']),
            $request->integer('per_page', 20)
        );

        return $this->success(AdminUserResource::collection($paginator));
    }

    /**
     * Show a single admin user.
     */
    public function show(AdminUser $adminUser): JsonResponse
    {
        $this->authorize('view', $adminUser);

        return $this->success(new AdminUserResource($adminUser->load('roles.permissions')));
    }

    /**
     * Create a new admin user.
     */
    public function store(CreateAdminUserRequest $request): JsonResponse
    {
        $this->authorize('create', AdminUser::class);

        $admin = $this->adminService->createAdminUser($request->validated());

        return $this->created(new AdminUserResource($admin));
    }

    /**
     * Update an admin user's details.
     */
    public function update(UpdateAdminUserRequest $request, AdminUser $adminUser): JsonResponse
    {
        $this->authorize('update', $adminUser);

        $admin = $this->adminService->updateAdminUser($adminUser->id, $request->validated());

        return $this->success(new AdminUserResource($admin));
    }

    /**
     * Suspend an admin user.
     */
    public function suspend(AdminUser $adminUser): JsonResponse
    {
        $this->authorize('suspend', $adminUser);

        $this->adminService->suspendAdminUser($adminUser->id);

        return $this->success(null, message: 'Admin user suspended.');
    }

    /**
     * Activate a previously suspended admin user.
     */
    public function activate(AdminUser $adminUser): JsonResponse
    {
        $this->authorize('update', $adminUser);

        $this->adminService->activateAdminUser($adminUser->id);

        return $this->success(null, message: 'Admin user activated.');
    }

    /**
     * Assign a role to an admin user.
     */
    public function assignRole(Request $request, AdminUser $adminUser): JsonResponse
    {
        $this->authorize('update', $adminUser);

        $request->validate(['role' => 'required|string']);

        $this->roleService->assignRole($adminUser, $request->input('role'));

        return $this->success(
            new AdminUserResource($adminUser->fresh()->load('roles')),
            message: 'Role assigned.'
        );
    }

    /**
     * Revoke a role from an admin user.
     */
    public function revokeRole(Request $request, AdminUser $adminUser): JsonResponse
    {
        $this->authorize('update', $adminUser);

        $request->validate(['role' => 'required|string']);

        $this->roleService->revokeRole($adminUser, $request->input('role'));

        return $this->success(null, message: 'Role revoked.');
    }
}
