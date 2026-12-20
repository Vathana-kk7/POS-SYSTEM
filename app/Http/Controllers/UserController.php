<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\SystemNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function __construct(private SystemNotificationService $notifications)
    {
        $this->middleware('permission:users.view')->only(['index', 'show', 'export']);
        $this->middleware('permission:users.create')->only('store');
        $this->middleware('permission:users.update')->only(['update', 'changeRole', 'changeStatus']);
        $this->middleware('permission:users.delete')->only('destroy');
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
            'role_id' => ['sometimes', 'nullable', 'integer', 'exists:roles,id'],
        ]);

        $users = $this->filteredUsers($validated)
            ->with(['role.permissions'])
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 10);

        $users->getCollection()->transform(function (User $user) {
            $user->setAttribute('permissions_count', $user->role?->permissions->count() ?? 0);

            return $user;
        });

        return response()->json([
            'status' => 'success',
            'data' => $users,
            'stats' => [
                'total_users' => User::count(),
                'active_users' => User::where('status', 'active')->count(),
                'inactive_users' => User::where('status', 'inactive')->count(),
                'total_roles' => Role::count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'avatar' => ['nullable', 'string', 'max:2048'],
        ]);

        $user = User::create($data)->load('role.permissions');
        $this->notifyChange($request, 'User added', "{$user->name} was added.", '/alluser');

        return response()->json([
            'status' => 'success',
            'message' => 'User created successfully.',
            'data' => $user,
        ], 201);
    }

    public function show(string $id)
    {
        $user = User::with(['role.permissions'])->findOrFail($id);
        $user->setAttribute('permissions_count', $user->role?->permissions->count() ?? 0);

        return response()->json(['status' => 'success', 'data' => $user]);
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
            'role_id' => ['sometimes', 'nullable', 'integer', 'exists:roles,id'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'avatar' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ]);

        if (array_key_exists('role_id', $data) && (int) $data['role_id'] !== (int) $user->role_id) {
            $this->assertAdminWillRemain($user, $data['role_id']);
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);
        if ($user->wasChanged()) {
            $this->notifyChange($request, 'User updated', "{$user->name}'s account was updated.", '/alluser');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'User updated successfully.',
            'data' => $user->fresh()->load('role.permissions'),
        ]);
    }

    public function changeRole(Request $request, string $id)
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);
        $user = User::findOrFail($id);
        $this->assertAdminWillRemain($user, $data['role_id']);
        $user->update(['role_id' => $data['role_id']]);
        $this->notifyChange($request, 'User role changed', "{$user->name}'s role was changed.", '/alluser');

        return response()->json([
            'status' => 'success',
            'message' => 'User role updated successfully.',
            'data' => $user->fresh()->load('role.permissions'),
        ]);
    }

    public function changeStatus(Request $request, string $id)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $user = User::findOrFail($id);
        $user->update(['status' => $data['status']]);
        $this->notifyChange($request, 'User status changed', "{$user->name}'s status was changed.", '/alluser');

        return response()->json([
            'status' => 'success',
            'message' => 'User status updated successfully.',
            'data' => $user->fresh()->load('role'),
        ]);
    }

    public function destroy(string $id)
    {
        $user = User::findOrFail($id);
        abort_if((int) $user->id === (int) auth()->id(), 422, 'You cannot delete your own account.');
        $this->assertAdminWillRemain($user, null);
        $name = $user->name;
        $user->delete();
        $this->notifications->notifyAdminsAndManagers(
            (int) auth()->id(),
            'User removed',
            "{$name}'s account was removed.",
            'users_roles',
            '/alluser',
        );

        return response()->json(['status' => 'success', 'message' => 'User deleted successfully.']);
    }

    public function bulkAction(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
        ]);
        $requiredPermission = $data['action'] === 'delete' ? 'users.delete' : 'users.update';
        abort_unless(
            $request->user()->isAdministrator() || $request->user()->hasPermission($requiredPermission),
            403,
            'Forbidden'
        );

        $selected = User::whereIn('id', $data['ids'])->get();
        if ($data['action'] === 'delete') {
            abort_if($selected->contains(fn (User $user) => (int) $user->id === (int) auth()->id()), 422, 'You cannot delete your own account.');
            foreach ($selected as $user) {
                $this->assertAdminWillRemain($user, null, $selected->pluck('id')->all());
            }
            DB::transaction(fn () => User::whereIn('id', $data['ids'])->delete());
        } else {
            User::whereIn('id', $data['ids'])->update([
                'status' => $data['action'] === 'activate' ? 'active' : 'inactive',
            ]);
        }
        $this->notifyChange(
            $request,
            'Users updated',
            count($data['ids']).' user account(s) were affected by a bulk action.',
            '/alluser',
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Bulk action completed successfully.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
            'role_id' => ['sometimes', 'nullable', 'integer', 'exists:roles,id'],
        ]);
        $users = $this->filteredUsers($filters)->with('role')->orderBy('name')->get();

        return response()->streamDownload(function () use ($users) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Name', 'Email', 'Phone', 'Role', 'Status', 'Last Login']);
            foreach ($users as $user) {
                fputcsv($output, [
                    $user->name,
                    $user->email,
                    $user->phone,
                    $user->role?->name,
                    $user->status,
                    $user->last_login_at?->toDateTimeString(),
                ]);
            }
            fclose($output);
        }, 'users.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredUsers(array $filters): Builder
    {
        return User::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['role_id'] ?? null, fn (Builder $query, int $roleId) => $query->where('role_id', $roleId));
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

    private function assertAdminWillRemain(User $user, ?int $newRoleId, array $excludedIds = []): void
    {
        $adminRoleIds = Role::whereIn('name', ['Admin', 'Super Admin'])->pluck('id');
        if (! $adminRoleIds->contains($user->role_id)) {
            return;
        }

        $willRemainAdmin = $newRoleId !== null && $adminRoleIds->contains((int) $newRoleId);
        if (! $willRemainAdmin) {
            $remainingAdmins = User::whereIn('role_id', $adminRoleIds)
                ->whereNotIn('id', array_unique([...$excludedIds, $user->id]))
                ->count();
            abort_if($remainingAdmins === 0, 422, 'The last administrator cannot be removed or reassigned.');
        }
    }
}
