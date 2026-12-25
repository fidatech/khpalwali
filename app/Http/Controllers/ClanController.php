<?php

namespace App\Http\Controllers;

use App\Exceptions\UserError;
use App\Models\Clan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The branches of the tribe (khel) and the branches under them. */
class ClanController extends CrudController
{
    protected string $model = Clan::class;

    protected string $route = 'clans';

    protected string $permission = 'clans';

    protected string $title = 'Branches';

    protected string $singular = 'Branch';

    protected string $icon = 'code-branch';

    protected array $search = ['name', 'name_local'];

    protected array $with = ['parent'];

    protected function query(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return Clan::query()->withCount('families')->when($request->user()->clanIds() !== null, fn ($q) => $q->whereIn('id', $request->user()->clanIds()));
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Branch name', 'rules' => ['required', 'string', 'max:150', Rule::unique('clans')->ignore($record?->id)], 'help' => 'In English letters, for example Babar Khel'],
            ['name' => 'name_local', 'label' => 'Name in Dari or Pashto', 'rules' => ['nullable', 'string', 'max:150']],
            ['name' => 'parent_id', 'label' => 'Is a part of', 'type' => 'select', 'search' => true,
                'options' => Clan::when($record, fn ($q) => $q->whereNotIn('id', Clan::withUnder($record->id)))->orderBy('name')->get()->mapWithKeys(fn (Clan $c) => [$c->id => $c->label()])->all(),
                'rules' => ['nullable', Rule::exists('clans', 'id')->whereNull('deleted_at')], 'help' => 'Leave empty for a main branch'],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true],
            ['name' => 'history', 'label' => 'History of this branch', 'type' => 'textarea', 'col' => 12, 'rules' => ['nullable', 'string', 'max:5000']],
        ];
    }

    protected function columns(): array
    {
        return [
            'Branch name' => fn (Clan $c) => $c->label(),
            'Is a part of' => fn (Clan $c) => $c->parent?->label(),
            'Families' => fn (Clan $c) => number_format($c->families_count),
            'Active' => fn (Clan $c) => $c->is_active ? __('Yes') : __('No'),
        ];
    }

    protected function beforeSave(array $data, ?Model $record, Request $request): array
    {
        // a circle (a branch under itself) can never be made
        if ($record && ! empty($data['parent_id']) && in_array((int) $data['parent_id'], Clan::withUnder($record->id), true)) {
            throw new UserError(__('A branch cannot be a part of itself.'));
        }

        return $data;
    }

    protected function deleteProblem(Model $record): ?string
    {
        return $record->families()->exists() || $record->children()->exists() ? __('This branch still has families or branches under it.') : null;
    }
}
