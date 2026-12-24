<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RoleAccessService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param list<int> $permissionIds */
    public function syncPermissions(User $actor, Role $role, array $permissionIds): Role
    {
        $this->authorize($actor);
        $validated = Validator::make(['permission_ids' => $permissionIds], [
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['required', 'integer', 'distinct', 'exists:permissions,id'],
        ])->validate();

        return DB::transaction(function () use ($actor, $role, $validated): Role {
            $lockedRole = Role::query()->lockForUpdate()->findOrFail($role->id);
            $oldPermissions = $lockedRole->permissions()->orderBy('permissions.name')->pluck('permissions.name')->all();
            $permissionIds = array_map('intval', $validated['permission_ids']);
            $lockedRole->permissions()->sync($permissionIds);
            $newPermissions = Permission::query()->whereKey($permissionIds)->orderBy('name')->pluck('name')->all();

            $this->auditLogger->record($actor, $lockedRole, 'role.permissions_updated',
                ['permissions' => $oldPermissions], ['permissions' => $newPermissions]);

            return $lockedRole->load('permissions');
        });
    }

    public function assignRole(User $actor, User $target, Role $role): User
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $target, $role): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($target->id);
            $oldRoleName = $lockedUser->role()->value('name');
            $lockedUser->role()->associate(Role::query()->findOrFail($role->id));
            $lockedUser->save();

            $this->auditLogger->record($actor, $lockedUser, 'user.role_assigned',
                ['role' => $oldRoleName], ['role' => $lockedUser->role()->value('name')]);

            return $lockedUser->load('role');
        });
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission('settings.manage')) {
            throw new AuthorizationException;
        }
    }
}
