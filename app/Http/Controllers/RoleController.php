<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\SystemNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function __construct(private SystemNotificationService $notifications)
    {
        $this->middleware('permission:roles.view')->only(['index', 'show', 'permissions']);
        $this->middleware('permission:roles.create')->only('store');
        $this->middleware('permission:roles.update')->only('update');
        $this->middleware('permission:roles.delete')->only('destroy');
        $this->middleware('permission:roles.assign_permissions')->only('syncPermissions');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
        ]);

        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->with('permissions:id,name,slug,module,description')
            ->with(['users' => fn ($query) => $query->select('id', 'name', 'email', 'role_id')])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($matches) => $matches->where('name', 'like', "%{$search}%")->orWhere('department', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $roles,
            'stats' => [
                'total_roles' => Role::count(),
                'active_roles' => Role::where('is_active', true)->count(),
                'total_permissions' => Permission::count(),
                'assigned_users' => User::whereNotNull('role_id')->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', 'unique:roles,slug'],
            'department' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]);

        $permissionIds = $data['permission_ids'] ?? [];
        unset($data['permission_ids']);
        $data['slug'] = $data['slug'] ?: $this->uniqueSlug($data['name']);
        $role = Role::create($data);
        $role->permissions()->sync($permissionIds);
        $this->notifyChange($request, 'Role added', "The {$role->name} role was created.", '/roles');

        return response()->json([
            'status' => 'success',
            'message' => 'Role created successfully.',
            'data' => $role->load('permissions')->loadCount(['permissions', 'users']),
        ], 201);
    }

    public function show(string $id)
    {
        return response()->json([
            'status' => 'success',
            'data' => Role::with(['permissions', 'users:id,name,email,role_id'])
                ->withCount(['permissions', 'users'])
                ->findOrFail($id),
        ]);
    }

    public function update(Request $request, string $id)
    {
        if ($request->exists('permission_ids')) {
            abort_unless(
                $request->user()->isAdministrator() || $request->user()->hasPermission('roles.assign_permissions'),
                403,
                'Forbidden'
            );
        }

        $role = Role::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role->id)],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', Rule::unique('roles', 'slug')->ignore($role->id)],
            'department' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]);

        $permissionIds = $data['permission_ids'] ?? null;
        unset($data['permission_ids']);
        if (array_key_exists('name', $data) && empty($data['slug'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $role->id);
        }
        $role->update($data);
        if ($permissionIds !== null) {
            $role->permissions()->sync($permissionIds);
        }
        $this->notifyChange($request, 'Role updated', "The {$role->name} role was updated.", '/roles');

        return response()->json([
            'status' => 'success',
            'message' => 'Role updated successfully.',
            'data' => $role->fresh()->load('permissions')->loadCount(['permissions', 'users']),
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $role = Role::withCount('users')->findOrFail($id);
        abort_if($role->users_count > 0, 422, 'This role is assigned to users and cannot be deleted.');
        $name = $role->name;
        $role->delete();
        $this->notifyChange($request, 'Role removed', "The {$name} role was removed.", '/roles');

        return response()->json(['status' => 'success', 'message' => 'Role deleted successfully.']);
    }

    public function permissions()
    {
        $permissions = Permission::orderBy('module')->orderBy('name')->get();

        return response()->json([
            'status' => 'success',
            'data' => $permissions->groupBy('module'),
        ]);
    }

    public function syncPermissions(Request $request, string $id)
    {
        $data = $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]);
        $role = Role::findOrFail($id);
        $role->permissions()->sync($data['permission_ids']);
        $this->notifyChange($request, 'Role permissions changed', "Permissions for {$role->name} were updated.", '/roles');

        return response()->json([
            'status' => 'success',
            'message' => 'Role permissions updated successfully.',
            'data' => $role->fresh()->load('permissions')->loadCount('permissions'),
        ]);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $suffix = 2;

        while (Role::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function notifyChange(Request $request, string $title, string $message, string $url): void
    {
        $this->notifications->notifyAdminsAndManagers(
            (int) $request->user()->id,
            $title,
            $message,
            'users_roles',
            $url,
        );
    }
}
