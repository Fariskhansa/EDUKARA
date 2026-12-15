<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminRoleController extends Controller
{
    public function index(Request $request): View
    {
        $roles = Role::query()
            ->with(['permissions', 'users'])
            ->withCount('users')
            ->orderBy('id')
            ->get();

        $selectedRoleId = $request->filled('role_id')
            ? (int) $request->input('role_id')
            : ($roles->first()?->id);

        $selectedRole = $roles->firstWhere('id', $selectedRoleId) ?? $roles->first();
        $permissionsByModule = Permission::orderBy('module')->orderBy('name')->get()->groupBy('module');

        return view('admin.roles', [
            'roles' => $roles,
            'selectedRole' => $selectedRole,
            'permissionsByModule' => $permissionsByModule,
        ]);
    }

    public function updatePermissions(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissionIds = array_map('intval', $validated['permission_ids'] ?? []);

        // Jaga agar role admin_sistem tidak kehilangan izin role.manage secara tidak sengaja
        if ($role->name === 'admin_sistem') {
            $roleManageId = Permission::where('name', 'role.manage')->value('id');
            if ($roleManageId && !in_array((int) $roleManageId, $permissionIds, true)) {
                $permissionIds[] = (int) $roleManageId;
            }
        }

        $role->permissions()->sync($permissionIds);

        ActivityLog::record('admin.role.permissions_updated', Auth::id(), $role, [
            'role' => $role->name,
            'permission_count' => count($permissionIds),
        ]);

        $msg = "Hak akses RBAC untuk role '{$role->display_name}' berhasil diperbarui.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : redirect()->route('admin.roles.index', ['role_id' => $role->id])->with('status', $msg);
    }
}
