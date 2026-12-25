<?php

namespace App\Http\Controllers;

use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The whole tribe as one tree: the tribe, its branches at every level, the families of a branch, the members of a
 * family. Branches come at once; families and members are fetched when someone opens them.
 */
class TribeController extends Controller
{
    private const MOST = 150;

    public function index(Request $request): View
    {
        Gate::authorize('clans.view');
        $user = $request->user();
        $rows = Clan::tree($user);
        $own = Family::toBase()->whereNull('deleted_at')->selectRaw('clan_id, count(*) as n')->groupBy('clan_id')->pluck('n', 'clan_id');
        $people = Person::toBase()->whereNull('deleted_at')->where('is_living', true)->whereNotNull('family_id')->selectRaw('clan_id, count(*) as n')->groupBy('clan_id')->pluck('n', 'clan_id');
        $openFamilies = $user->can('families.view');

        $counts = fn (int $f, int $p) => trans_choice(':count family|:count families', $f, ['count' => number_format($f)]).' · '.trans_choice(':count person|:count people', $p, ['count' => number_format($p)]);
        $under = $rows->groupBy(fn (array $row) => $rows->has($row['clan']->parent_id) ? $row['clan']->parent_id : 0);
        $node = function (array $row) use (&$node, $under, $own, $people, $counts, $openFamilies): array {
            $id = $row['clan']->id;
            $children = ($under[$id] ?? collect())->map(fn (array $r) => $node($r))->values()->all();
            if ($openFamilies && ($n = (int) ($own[$id] ?? 0))) {
                $children[] = ['id' => 'g'.$id, 'kind' => 'group', 'name' => trans_choice(':count family|:count families', $n, ['count' => number_format($n)]), 'sub' => $children ? __('directly in this branch') : '',
                    'load' => route('tribe.families', ['id' => $id], false), 'children' => []];
            }

            return ['id' => 'c'.$id, 'kind' => 'branch', 'depth' => $row['depth'] + 1, 'name' => $row['clan']->label(), 'sub' => $counts((int) $own->only($row['ids'])->sum(), (int) $people->only($row['ids'])->sum()),
                'link' => $openFamilies ? __('List of families') : '', 'url' => $openFamilies ? route('families.index', ['clan' => $id], false) : null, 'children' => $children];
        };
        $branches = ($under[0] ?? collect())->map(fn (array $r) => $node($r))->values()->all();

        // a representative of one branch starts from that branch; the others from the tribe itself
        $name = (text_dir() === 'rtl' ? setting('company_name_local') : null) ?: setting('company_name', config('app.name'));
        $root = $user->clan_id && count($branches) === 1 ? $branches[0]
            : ['id' => 'tribe', 'kind' => 'tribe', 'name' => $name, 'sub' => $counts((int) $own->sum(), (int) $people->sum()), 'children' => $branches];

        return view('tree.tribe', ['tree' => $root, 'name' => $root['name'], 'count' => $rows->count(), 'levels' => $rows->isEmpty() ? 0 : $rows->max('depth') + 1]);
    }

    /** The families that belong to this very branch, not to a branch under it. */
    public function families(Request $request): JsonResponse
    {
        Gate::authorize('clans.view');
        Gate::authorize('families.view');
        $user = $request->user();
        $id = (int) $request->route('id');
        abort_unless($user->mayOpenClan($id), 404);

        $query = Family::where('clan_id', $id)->with(['head.father', 'head.marriagesAsWife.husband'])->withCount(['members' => fn ($q) => $q->where('is_living', true)]);
        $all = (clone $query)->count();
        $children = $query->orderBy('id')->limit(self::MOST)->get()->map(fn (Family $f) => [
            'id' => 'f'.$f->id, 'kind' => 'family', 'name' => $f->label($user), 'sub' => trans_choice(':count person|:count people', $f->members_count, ['count' => $f->members_count]).($f->place() ? ' · '.$f->place() : ''),
            'link' => $f->code, 'url' => route('families.show', ['id' => $f->id], false), 'load' => route('tribe.members', ['id' => $f->id], false), 'children' => [],
        ])->all();
        if ($all > self::MOST) {
            $children[] = ['id' => 'm'.$id, 'kind' => 'group', 'name' => __(':count more', ['count' => number_format($all - self::MOST)]), 'sub' => '', 'link' => __('List of families'), 'url' => route('families.index', ['clan' => $id], false), 'children' => []];
        }

        return response()->json(['children' => $children]);
    }

    public function members(Request $request): JsonResponse
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $family = Family::visibleTo($user)->findOrFail($request->route('id'));
        $order = array_flip(array_keys(Person::RELATIONS));

        return response()->json(['children' => $family->members()->with(['father', 'marriagesAsWife.husband'])->get()
            ->sortBy(fn (Person $p) => [$order[$p->relation] ?? 99, $p->birth_year ?? 9999])
            ->map(fn (Person $p) => ['id' => 'p'.$p->id, 'kind' => 'person', 'g' => $p->gender, 'living' => $p->is_living, 'name' => $p->shownName($user),
                'sub' => implode(' · ', array_filter([__(Person::RELATIONS[$p->relation] ?? ''), $p->years()])), 'link' => $p->code, 'url' => route('people.show', ['id' => $p->id], false), 'children' => []])->values()->all()]);
    }
}
