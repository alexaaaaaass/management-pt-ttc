<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));

        $query = Role::with('permissions')->withCount('permissions');

        if ($search = $request->input('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolePivotKey = config('permission.column_names.role_pivot_key') ?: 'role_id';

        $userCounts = DB::table($modelHasRolesTable)
            ->select($rolePivotKey, DB::raw('COUNT(*) as total'))
            ->where('model_type', User::class)
            ->groupBy($rolePivotKey)
            ->pluck('total', $rolePivotKey);

        $paginator = $query->orderBy('name')->paginate($perPage);

        $roles = $paginator->getCollection()->map(fn (Role $r) => [
            'id'                => $r->id,
            'name'              => $r->name,
            'guard_name'        => $r->guard_name,
            'users_count'       => (int) ($userCounts[$r->id] ?? 0),
            'permissions_count' => $r->permissions_count,
            'permissions'       => $r->permissions->pluck('name'),
        ]);

        return response()->json([
            'data' => $roles->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function show(Role $role): JsonResponse
    {
        $this->authorize('view', $role);

        $role->load('permissions');

        return response()->json([
            'data' => [
                'id'                => $role->id,
                'name'              => $role->name,
                'guard_name'        => $role->guard_name,
                'permissions_count' => $role->permissions_count,
                'permissions'       => $role->permissions->pluck('name'),
            ],
        ]);
    }

    public function permissions(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $permissions = Permission::orderBy('name')->pluck('name');

        return response()->json(['data' => $permissions]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Role::class);

        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:100', 'unique:roles,name'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        $role = Role::create([
            'name'       => $validated['name'],
            'guard_name' => 'web',
        ]);

        if (!empty($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'message' => 'Role berhasil ditambahkan.',
            'data'    => $role->load('permissions'),
        ], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $this->authorize('update', $role);

        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:100', 'unique:roles,name,' . $role->id],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        $role->update(['name' => $validated['name']]);

        if (isset($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'message' => 'Role berhasil diperbarui.',
            'data'    => $role->load('permissions'),
        ]);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('delete', $role);

        if ($role->name === 'super_admin') {
            return response()->json([
                'message' => 'Role super_admin tidak dapat dihapus.',
            ], 422);
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'message' => 'Role berhasil dihapus.',
        ]);
    }
}

