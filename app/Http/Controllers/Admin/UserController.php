<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\UserError;
use App\Http\Controllers\CrudController;
use App\Models\Clan;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserController extends CrudController
{
    protected string $model = User::class;

    protected string $route = 'users';

    protected string $permission = 'users';

    protected string $title = 'Users';

    protected string $singular = 'User';

    protected string $icon = 'users';

    protected array $search = ['name', 'email'];

    protected array $with = ['roles', 'clan'];

    protected function fields(?Model $record): array
    {
        Permissions::sync();

        return [
            ['name' => 'name', 'label' => 'Full name', 'rules' => ['required', 'string', 'max:255']],
            ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'rules' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($record?->id)]],
            ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'rules' => [$record ? 'nullable' : 'required', Password::min(8)],
                'help' => $record ? 'Leave empty to keep the current password' : 'At least 8 characters'],
            ['name' => 'role', 'label' => 'Role', 'type' => 'select', 'virtual' => true, 'value' => $record?->roles->first()?->name,
                'options' => Role::orderBy('name')->pluck('name')->mapWithKeys(fn (string $n) => [$n => __($n)])->all(), 'rules' => ['required', 'exists:roles,name']],
            ['name' => 'clan_id', 'label' => 'Works only with this branch', 'type' => 'select', 'search' => true,
                'options' => Clan::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (Clan $c) => [$c->id => $c->label()])->all(),
                'rules' => ['nullable', 'required_if:role,'.Roles::REPRESENTATIVE, Rule::exists('clans', 'id')->whereNull('deleted_at')],
                'help' => 'Leave empty for someone who works with every branch. A family representative always has one.'],
            ['name' => 'person_id', 'label' => 'His or her own record in the register', 'type' => 'person', 'rules' => ['nullable', 'integer', Rule::exists('people', 'id')->whereNull('deleted_at')],
                'help' => 'With this the system knows his relatives, and never asks him to check their need.'],
            ['name' => 'calendar', 'label' => 'Calendar', 'type' => 'select', 'default' => 'shamsi',
                'options' => ['gregorian' => __('Gregorian (27/10/2026)'), 'shamsi' => __('Solar Hijri (1405/08/05)')], 'rules' => ['required', 'in:gregorian,shamsi']],
            ['name' => 'is_active', 'label' => 'May sign in', 'type' => 'checkbox', 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Full name' => fn (User $u) => $u->name,
            'Email address' => fn (User $u) => $u->email,
            'Branch' => fn (User $u) => $u->clan?->label() ?? __('Every branch'),
            'Role' => fn (User $u) => $u->roles->map(fn ($r) => __($r->name))->implode(', '),
            'May sign in' => fn (User $u) => $u->is_active ? __('Yes') : __('No'),
        ];
    }

    protected function beforeSave(array $data, ?Model $record, Request $request): array
    {
        // nobody can lock themselves out
        if ($record && $record->is($request->user())) {
            $data['is_active'] = true;
        }

        return $data;
    }

    private function hasAll($permissions, User $user): bool
    {
        return $permissions->every(fn ($p) => $user->can($p->name));
    }

    protected function canEdit(Model $record): bool
    {
        // whoever may change a user may change his password too, so never someone who can do more than himself
        return $this->hasAll($record->getAllPermissions(), request()->user()) && (request()->user()->isAdmin() || ! $record->isAdmin());
    }

    protected function afterSave(Model $record, array $virtual, Request $request, bool $created): void
    {
        if ($virtual['role'] === User::ADMIN_ROLE && ! $request->user()->isAdmin()) {
            throw new UserError(__('Only an administrator can make another administrator.'));
        }
        if (! $this->hasAll(Role::findByName($virtual['role'], 'web')->permissions, $request->user())) {
            throw new UserError(__('You cannot give a role that may do more than you.'));
        }
        $keepAdmin = $record->is($request->user()) && $record->isAdmin();
        $record->syncRoles([$keepAdmin ? User::ADMIN_ROLE : $virtual['role']]);
    }

    protected function deleteProblem(Model $record): ?string
    {
        if ($record->is(request()->user())) {
            return __('You cannot delete your own user.');
        }

        return $record->isAdmin() && User::role(User::ADMIN_ROLE)->count() < 2 ? __('The last administrator cannot be deleted.') : null;
    }
}
