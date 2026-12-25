<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** The usual jobs in a community. A community may change them or add its own. */
class Roles
{
    public const REPRESENTATIVE = 'Family Representative';

    public const DEFAULTS = [
        'Shura Member' => ['clans.view', 'families.view', 'needs.view', 'decisions.manage', 'audit.view'],
        'Coordinator' => ['clans.view', 'families.view', 'families.manage', 'contacts.view', 'women.view', 'verify.manage', 'needs.view', 'needs.manage'],
        // works in one branch only
        self::REPRESENTATIVE => ['clans.view', 'families.view', 'families.manage', 'contacts.view', 'women.view'],
        // opens only the families he was asked to visit
        'Field Staff' => ['visits.manage'],
    ];

    /** A role that already exists keeps the permissions it has now. */
    public static function createDefaults(): void
    {
        Permissions::sync();
        Role::findOrCreate(User::ADMIN_ROLE, 'web');

        foreach (self::DEFAULTS as $name => $permissions) {
            if (! Role::where('name', $name)->where('guard_name', 'web')->exists()) {
                Role::create(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
