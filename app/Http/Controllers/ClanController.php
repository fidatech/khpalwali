<?php

namespace App\Http\Controllers;

use App\Exceptions\UserError;
use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The branches of the tribe (khel), the branches under them, and so on: as many levels as the tribe has. */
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

    /** The whole tribe as a tree. A search, and the list of deleted ones, stay a flat list. */
    public function index(Request $request): View
    {
        if (trim((string) $request->query('q')) !== '' || $request->boolean('deleted')) {
            return parent::index($request);
        }
        Gate::authorize('clans.view');
        $tree = Clan::tree($request->user());
        $families = Family::toBase()->whereNull('deleted_at')->selectRaw('clan_id, count(*) as n')->groupBy('clan_id')->pluck('n', 'clan_id');
        $people = Person::toBase()->whereNull('deleted_at')->where('is_living', true)->selectRaw('clan_id, count(*) as n')->groupBy('clan_id')->pluck('n', 'clan_id');

        return view('clans.index', [
            'rows' => $tree->map(fn (array $row) => $row + [
                'families' => (int) $families->only($row['ids'])->sum(), 'people' => (int) $people->only($row['ids'])->sum(), 'subs' => count($row['ids']) - 1,
            ]),
            'levels' => $tree->isEmpty() ? 0 : $tree->max('depth') + 1,
            'canManage' => $request->user()->can('clans.manage'),
        ]);
    }

    /** Many branches at once, written as a list: a dash for every level down. */
    public function many(Request $request): View
    {
        Gate::authorize('clans.manage');

        return view('clans.many', ['options' => Clan::options($request->user()), 'parent' => (int) $request->query('parent')]);
    }

    public function storeMany(Request $request): RedirectResponse
    {
        Gate::authorize('clans.manage');
        $options = Clan::options($request->user());
        $data = $request->validate(['parent_id' => [$request->user()->clan_id ? 'required' : 'nullable', Rule::in(array_keys($options))], 'list' => ['required', 'string', 'max:20000']], [], ['parent_id' => __('is a part of'), 'list' => __('list')]);

        $made = DB::transaction(function () use ($data) {
            $made = 0;
            $at = [(int) ($data['parent_id'] ?? 0) ?: null];   // the branch each level hangs under
            foreach (preg_split('/\R/u', $data['list']) as $i => $line) {
                if (trim($line) === '') {
                    continue;
                }
                preg_match('/^[\s\-–—•*]*/u', $line, $start);
                $depth = preg_match_all('/[\-–—•*]/u', $start[0]);
                [$name, $local] = array_pad(array_map('trim', explode('|', mb_substr($line, mb_strlen($start[0])), 2)), 2, null);
                if ($name === '' || mb_strlen($name) > 150 || mb_strlen((string) $local) > 150) {
                    throw ValidationException::withMessages(['list' => __('Line :n has no name, or a name that is too long.', ['n' => $i + 1])]);
                }
                if (! array_key_exists($depth, $at)) {
                    throw ValidationException::withMessages(['list' => __('Line :n goes down more than one level at once.', ['n' => $i + 1])]);
                }
                // written in Dari or Pashto only: the same name serves for both
                $local = $local ?: (preg_match('/\p{Arabic}/u', $name) ? $name : null);
                $clan = Clan::where('parent_id', $at[$depth])->where('name', $name)->first();
                if (! $clan) {
                    $clan = Clan::create(['parent_id' => $at[$depth], 'name' => $name, 'name_local' => $local, 'is_active' => true]);
                    $made++;
                }
                $at = array_slice($at, 0, $depth + 1);
                $at[] = $clan->id;
            }

            return $made;
        });

        return redirect()->route('clans.index')->with('success', trans_choice(':count branch was added.|:count branches were added.', $made, ['count' => $made]));
    }

    protected function fields(?Model $record): array
    {
        $user = request()->user();
        $own = $record ? Clan::withUnder($record->id) : [];
        // the place of a branch that this user may not see stays as it is
        $parents = array_diff_key(Clan::options($user), array_flip($own));
        if ($record?->parent_id && ! isset($parents[$record->parent_id])) {
            $parents[$record->parent_id] = $record->parent?->path() ?? '?';
        }

        return [
            ['name' => 'name', 'label' => 'Branch name', 'rules' => ['required', 'string', 'max:150', Rule::unique('clans')->ignore($record?->id)->whereNull('deleted_at')->where(fn ($q) => request()->input('parent_id') ? $q->where('parent_id', (int) request()->input('parent_id')) : $q->whereNull('parent_id'))], 'help' => 'In English letters, for example Babar Khail'],
            ['name' => 'name_local', 'label' => 'Name in Dari or Pashto', 'rules' => ['nullable', 'string', 'max:150']],
            ['name' => 'parent_id', 'label' => 'Is a part of', 'type' => 'select', 'search' => true, 'options' => $parents, 'default' => (int) request()->query('parent') ?: null,
                'rules' => [$user->clan_id ? 'required' : 'nullable', Rule::in(array_keys($parents))], 'help' => 'Leave empty for a main branch'],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true],
            ['name' => 'history', 'label' => 'History of this branch', 'type' => 'textarea', 'col' => 12, 'rules' => ['nullable', 'string', 'max:5000']],
        ];
    }

    protected function columns(): array
    {
        return [
            'Branch name' => fn (Clan $c) => $c->label(),
            'Is a part of' => fn (Clan $c) => $c->parent?->path(),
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
