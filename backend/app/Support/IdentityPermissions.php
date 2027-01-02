<?php

namespace App\Support;

use App\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The identity module's ticks on the access screen. What a role is given here follows from the role lists that
 * guard the routes (UserRole::identity*), so the screen shows what the role can really do.
 */
final class IdentityPermissions
{
    public const ALL = ['identity.view', 'identity.manage', 'identity.approve'];

    /** @return list<string> */
    public static function defaultsFor(string $role): array
    {
        return array_keys(array_filter([
            'identity.view' => in_array($role, UserRole::identityViewers(), true),
            'identity.manage' => in_array($role, UserRole::identityManagers(), true),
            'identity.approve' => in_array($role, UserRole::identityApprovers(), true),
        ]));
    }

    /** Tick, for every role that exists, what it does in the module. It only adds. */
    public static function grant(): void
    {
        foreach (self::ALL as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (Role::where('guard_name', 'web')->whereIn('name', UserRole::identityViewers())->get() as $role) {
            $role->givePermissionTo(self::defaultsFor($role->name));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
