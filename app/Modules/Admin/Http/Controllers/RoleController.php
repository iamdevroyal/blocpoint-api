<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Resources\RoleResource;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Services\RoleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    use ApiResponse;

    public function __construct(protected RoleService $roleService)
    {
    }

    /**
     * List all roles with their permissions.
     */
    public function index(): JsonResponse
    {
        return $this->success(
            RoleResource::collection($this->roleService->allRoles())
        );
    }

    /**
     * Create a new role.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'         => 'required|string|alpha_dash|max:50',
            'display_name' => 'required|string|max:100',
            'description'  => 'nullable|string',
        ]);

        $role = $this->roleService->createRole($data);

        return $this->created(new RoleResource($role));
    }

    /**
     * Update role display name / description.
     */
    public function update(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate([
            'display_name' => 'sometimes|string|max:100',
            'description'  => 'nullable|string',
        ]);

        $role->update($data);

        return $this->success(new RoleResource($role->fresh('permissions')));
    }

    /**
     * Sync all permissions for a role (replace existing set).
     */
    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $request->validate([
            'permissions'   => 'required|array',
            'permissions.*' => 'string',
        ]);

        $this->roleService->syncPermissions($role, $request->input('permissions'));

        return $this->success(
            new RoleResource($role->fresh()->load('permissions')),
            message: 'Permissions synced.'
        );
    }
}
