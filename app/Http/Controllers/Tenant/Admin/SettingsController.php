<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentStepUpMiddleware;
use App\Models\DesaSetting;
use App\Models\Mutasi;
use App\Models\Penduduk;
use App\Models\User;
use App\Services\Auth\SessionRevocationService;
use App\Services\Auth\TwoFactorService;
use App\Services\Security\RoleHierarchyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SettingsController extends Controller
{
    public function __construct(
        protected RoleHierarchyService $roleHierarchy,
        protected SessionRevocationService $sessionRevocation,
        protected TwoFactorService $twoFactorService,
    ) {}

    public function index()
    {
        Gate::authorize('settings.view');

        $stats = [
            'totalUsers' => User::count(),
            'totalRoles' => Role::count(),
            'totalPenduduk' => Penduduk::count(),
            'totalKK' => Penduduk::select('nkk')->distinct()->count(),
            'totalMutasi' => Mutasi::count(),
        ];

        $users = User::with(['roles', 'permissions'])->get()->map(function (User $u) {
            $data = $u->toArray();
            $data['two_factor_enabled'] = $u->hasTwoFactorEnabled();

            return $data;
        });
        $roles = Role::with('permissions')->get();
        $permissions = Permission::all();
        $desa_settings = DesaSetting::all()->keyBy('key');

        return Inertia::render('Tenant/Settings/Index', [
            'users' => $users,
            'roles' => $roles,
            'permissions' => $permissions,
            'permissions_structure' => config('permissions'),
            'stats' => $stats,
            'desa_settings' => $desa_settings,
        ]);
    }

    public function users()
    {
        Gate::authorize('users.manage');

        return redirect()->route('settings.index', ['tab' => 'users']);
    }

    public function updateUser(Request $request, User $user)
    {
        Gate::authorize('users.edit');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'password' => ['nullable', Password::defaults()],
            'password_confirmation' => 'nullable|required_with:password|same:password',
            'role' => 'required|exists:roles,id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $targetRole = Role::findOrFail($validated['role']);
        $requestedPermissions = $request->has('permissions') ? ($validated['permissions'] ?? []) : null;

        // Enforce strict hierarchy & anti-escalation BEFORE try/catch so 403/422 is deterministic
        $this->roleHierarchy->assertCanManageTargetUser($actor, $user, allowSelfNonRoleEdit: true);
        $this->roleHierarchy->assertCanAssignRole($actor, $targetRole, $user);
        $this->roleHierarchy->assertCanManageDirectPermissions($actor, $requestedPermissions, $user);
        $this->roleHierarchy->assertNotRemovingLastSuperAdmin($user, $targetRole->name);

        if ($user->hasRole('Super Admin') || $targetRole->name === 'Super Admin') {
            if ($stepUpResponse = EnsureRecentStepUpMiddleware::requireStrict($request)) {
                return $stepUpResponse;
            }
        }

        $oldRoles = $user->getRoleNames()->values()->all();
        $oldDirectPermissions = $user->permissions()->pluck('name')->sort()->values()->all();

        try {
            $user->name = $validated['name'];
            $user->email = $validated['email'];

            $passwordChanged = ! empty($validated['password']);
            if ($passwordChanged) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();
            $user->syncRoles([$targetRole->name]);

            if ($passwordChanged) {
                if ($user->id === $actor->id) {
                    $this->sessionRevocation->revokeOtherSessionsForCurrentUser($request, $user, $validated['password']);
                } else {
                    $this->sessionRevocation->revokeAllSessionsForUser($user);
                }
            }

            if ($requestedPermissions !== null && $this->roleHierarchy->isSuperAdmin($actor)) {
                $permissionNames = Permission::whereIn('id', $requestedPermissions)->pluck('name')->all();
                $user->syncPermissions($permissionNames);
            }

            $newRoles = $user->fresh()->getRoleNames()->values()->all();
            $newDirectPermissions = $user->fresh()->permissions()->pluck('name')->sort()->values()->all();

            activity('rbac')
                ->causedBy($actor)
                ->performedOn($user)
                ->withProperties([
                    'action' => 'user.updated',
                    'target_user_id' => $user->id,
                    'old_roles' => $oldRoles,
                    'new_roles' => $newRoles,
                    'old_direct_permissions' => $oldDirectPermissions,
                    'new_direct_permissions' => $newDirectPermissions,
                    'password_changed' => ! empty($validated['password']),
                ])
                ->log('Memperbarui akun pengguna dan penetapan role');

            return redirect()->back()->with('success', 'User berhasil diperbarui!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memperbarui user.');
        }
    }

    public function createUser(Request $request)
    {
        Gate::authorize('users.create');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => ['required', Password::defaults(), 'confirmed'],
            'role' => 'required|exists:roles,id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $targetRole = Role::findOrFail($validated['role']);
        $requestedPermissions = $request->has('permissions') ? ($validated['permissions'] ?? []) : null;

        // Enforce strict hierarchy & anti-escalation BEFORE try/catch so 403 is deterministic
        $this->roleHierarchy->assertCanAssignRole($actor, $targetRole);
        $this->roleHierarchy->assertCanManageDirectPermissions($actor, $requestedPermissions);

        if ($targetRole->name === 'Super Admin') {
            if ($stepUpResponse = EnsureRecentStepUpMiddleware::requireStrict($request)) {
                return $stepUpResponse;
            }
        }

        try {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $user->assignRole($targetRole->name);

            $assignedDirectPermissions = [];
            if (! empty($requestedPermissions) && $this->roleHierarchy->isSuperAdmin($actor)) {
                $assignedDirectPermissions = Permission::whereIn('id', $requestedPermissions)->pluck('name')->sort()->values()->all();
                $user->syncPermissions($assignedDirectPermissions);
            }

            activity('rbac')
                ->causedBy($actor)
                ->performedOn($user)
                ->withProperties([
                    'action' => 'user.created',
                    'target_user_id' => $user->id,
                    'new_roles' => [$targetRole->name],
                    'new_direct_permissions' => $assignedDirectPermissions,
                ])
                ->log('Membuat akun pengguna baru dengan role '.$targetRole->name);

            return redirect()->back()->with('success', 'User berhasil dibuat!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat membuat user.');
        }
    }

    public function deleteUser(Request $request, User $user)
    {
        Gate::authorize('users.delete');

        /** @var User $actor */
        $actor = Auth::user();

        $this->roleHierarchy->assertCanManageTargetUser($actor, $user, allowSelfNonRoleEdit: false);
        $this->roleHierarchy->assertNotRemovingLastSuperAdmin($user);

        if ($user->hasRole('Super Admin')) {
            if ($stepUpResponse = EnsureRecentStepUpMiddleware::requireStrict($request)) {
                return $stepUpResponse;
            }
        }

        $deletedRoles = $user->getRoleNames()->values()->all();
        $deletedUserId = $user->id;

        $user->delete();

        activity('rbac')
            ->causedBy($actor)
            ->withProperties([
                'action' => 'user.deleted',
                'target_user_id' => $deletedUserId,
                'old_roles' => $deletedRoles,
            ])
            ->log('Menghapus akun pengguna #'.$deletedUserId);

        return redirect()->back()->with('success', 'User berhasil dihapus!');
    }

    public function resetUserTwoFactor(Request $request, User $user)
    {
        Gate::authorize('users.edit');

        /** @var User $actor */
        $actor = Auth::user();

        if (! $this->roleHierarchy->isSuperAdmin($actor)) {
            abort(403, 'Hanya Super Admin yang berhak mereset 2FA pengguna lain.');
        }

        if ($actor->id === $user->id) {
            abort(403, 'Gunakan menu pengelolaan 2FA pribadi untuk menonaktifkan 2FA akun Anda sendiri.');
        }

        if ($stepUpResponse = EnsureRecentStepUpMiddleware::requireStrict($request)) {
            return $stepUpResponse;
        }

        $this->twoFactorService->clearTwoFactor($user);
        $this->sessionRevocation->revokeAllSessionsForUser($user);

        activity('rbac')
            ->causedBy($actor)
            ->performedOn($user)
            ->withProperties([
                'action' => 'two_factor_reset_by_admin',
                'target_user_id' => $user->id,
                'ip' => (string) ($request->ip() ?? 'unknown'),
            ])
            ->event('two_factor_reset_by_admin')
            ->log('Mereset 2FA pengguna #'.$user->id);

        activity('auth')
            ->causedBy($actor)
            ->performedOn($user)
            ->withProperties([
                'target_user_id' => $user->id,
                'ip' => (string) ($request->ip() ?? 'unknown'),
            ])
            ->event('two_factor_reset_by_admin')
            ->log('two_factor_reset_by_admin');

        return redirect()->back()->with('success', '2FA pengguna berhasil direset dan seluruh sesi aktifnya telah dicabut.');
    }

    public function updateRole(Request $request, Role $role)
    {
        Gate::authorize('roles.edit');

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $requestedPermissions = $validated['permissions'] ?? [];

        $this->roleHierarchy->assertCanManageRole($actor, $role, $validated['name'], $requestedPermissions);

        $oldName = $role->name;
        $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

        try {
            $role->name = $validated['name'];
            $role->save();

            $permissionNames = ! empty($requestedPermissions)
                ? Permission::whereIn('id', $requestedPermissions)->pluck('name')->sort()->values()->all()
                : [];
            $role->syncPermissions($permissionNames);

            activity('rbac')
                ->causedBy($actor)
                ->performedOn($role)
                ->withProperties([
                    'action' => 'role.updated',
                    'old_name' => $oldName,
                    'new_name' => $role->name,
                    'old_permissions_count' => count($oldPermissions),
                    'new_permissions_count' => count($permissionNames),
                ])
                ->log('Memperbarui role '.$role->name);

            return redirect()->back()->with('success', 'Role berhasil diperbarui!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memperbarui role.');
        }
    }

    public function createRole(Request $request)
    {
        Gate::authorize('roles.create');

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $requestedPermissions = $validated['permissions'] ?? [];

        $this->roleHierarchy->assertCanManageRole($actor, null, $validated['name'], $requestedPermissions);

        try {
            $role = Role::create(['name' => $validated['name'], 'guard_name' => 'web']);

            $permissionNames = [];
            if (! empty($requestedPermissions)) {
                $permissionNames = Permission::whereIn('id', $requestedPermissions)->pluck('name')->sort()->values()->all();
                $role->givePermissionTo($permissionNames);
            }

            activity('rbac')
                ->causedBy($actor)
                ->performedOn($role)
                ->withProperties([
                    'action' => 'role.created',
                    'role_name' => $role->name,
                    'permissions_count' => count($permissionNames),
                ])
                ->log('Membuat role baru '.$role->name);

            return redirect()->back()->with('success', 'Role berhasil dibuat!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat membuat role.');
        }
    }

    public function deleteRole(Role $role)
    {
        Gate::authorize('roles.delete');

        /** @var User $actor */
        $actor = Auth::user();

        $this->roleHierarchy->assertCanManageRole($actor, $role, isDelete: true);

        if ($role->users()->count() > 0) {
            return redirect()->back()->with('error', 'Role tidak dapat dihapus karena masih digunakan oleh user!');
        }

        $deletedRoleName = $role->name;
        $role->delete();

        activity('rbac')
            ->causedBy($actor)
            ->withProperties([
                'action' => 'role.deleted',
                'role_name' => $deletedRoleName,
            ])
            ->log('Menghapus role '.$deletedRoleName);

        return redirect()->back()->with('success', 'Role berhasil dihapus!');
    }
}
