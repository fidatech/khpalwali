<?php

namespace App\Tenancy;

use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Roles;

/** The first records of a new community: permissions, roles, its administrator and the settings. */
class TenantSetup
{
    /** Records every community needs and that a new version may add to. */
    public function baseData(): void
    {
        Permissions::sync();
    }

    public function run(Tenant $tenant, array $data): void
    {
        $this->baseData();
        Roles::createDefaults();

        User::create([
            'name' => $data['owner_name'],
            'email' => strtolower($data['owner_email']),
            'password' => $data['owner_password'],
            'calendar' => 'shamsi',
        ])->assignRole(User::ADMIN_ROLE);

        foreach (Setting::DEFAULTS + ['company_name' => $tenant->name, 'company_name_local' => $tenant->name_local] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
