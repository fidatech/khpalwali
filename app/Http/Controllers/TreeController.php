<?php

namespace App\Http\Controllers;

use App\Models\Clan;
use App\Models\Person;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** The family tree: a person, the children under him, their children, and so on. */
class TreeController extends Controller
{
    /** Generations sent at once; the rest is fetched when someone opens it. */
    private const DEPTH = 4;

    private const MOST = 1500;

    public function index(Request $request): View
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $clan = (int) $request->query('clan');

        // the oldest known people: nobody above them, somebody under them
        $roots = Person::visibleTo($user)->where('gender', 'm')->whereNull('father_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('people as c')->whereColumn('c.father_id', 'people.id')->whereNull('c.deleted_at'))
            ->when($clan, fn ($q) => $q->whereIn('clan_id', Clan::withUnder($clan)))
            ->with('clan')->withCount(['children as sons' => fn ($q) => $q])->orderBy('name')->paginate(per_page(30))->withQueryString();

        $root = $request->query('root') ? Person::visibleTo($user)->with(['father', 'marriagesAsWife.husband'])->findOrFail((int) $request->query('root')) : null;

        return view('tree.index', [
            'roots' => $roots, 'root' => $root, 'user' => $user, 'clans' => Clan::options($user), 'clan' => $clan,
            'tree' => $root ? $this->branch($root, $user) : null,
            'above' => $root ? $this->above($root, $user) : [],
        ]);
    }

    /** More generations under one person. */
    public function data(Request $request): JsonResponse
    {
        Gate::authorize('families.view');

        return response()->json($this->branch(Person::visibleTo($request->user())->findOrFail($request->route('id')), $request->user()));
    }

    /** @return list<Person> father, grandfather ... as far as this user may see */
    private function above(Person $person, User $user): array
    {
        $line = [];
        while ($person->father_id && count($line) < 40 && ($person = Person::visibleTo($user)->find($person->father_id))) {
            array_unshift($line, $person);
        }

        return $line;
    }

    private function branch(Person $root, User $user): array
    {
        $with = ['father', 'marriagesAsHusband.wife.father', 'marriagesAsHusband.wife.marriagesAsWife.husband', 'marriagesAsWife.husband'];
        $root->loadMissing($with);
        $all = collect([$root]);
        $level = collect([$root]);
        for ($i = 1; $i <= self::DEPTH && $level->isNotEmpty() && $all->count() < self::MOST; $i++) {
            $level = $this->under($level, $root, $user)->with($with)->orderByRaw('birth_year is null')->orderBy('birth_year')->orderBy('id')->limit(self::MOST)->get()
                ->reject(fn (Person $p) => $all->contains('id', $p->id))->values();
            $all = $all->concat($level);
        }
        // who has children that were not sent
        $more = $this->under($all, $root, $user)->whereNotIn('id', $all->pluck('id'))->get(['id', 'father_id', 'mother_id'])
            ->flatMap(fn (Person $p) => [$p->father_id, $p->mother_id])->filter()->flip();
        $byParent = $all->reject(fn (Person $p) => $p->id === $root->id)
            ->groupBy(fn (Person $p) => $root->gender === 'f' && $p->mother_id === $root->id ? $root->id : $p->father_id);

        return $this->node($root, $byParent, $more, $user);
    }

    /** Children through the father; under a woman only when the tree starts from her. */
    private function under(Collection $parents, Person $root, User $user)
    {
        return Person::visibleTo($user)->where(fn ($q) => $q->whereIn('father_id', $parents->where('gender', 'm')->pluck('id'))
            ->when($root->gender === 'f' && $parents->contains('id', $root->id), fn ($i) => $i->orWhere('mother_id', $root->id)));
    }

    private function node(Person $p, Collection $byParent, Collection $more, User $user): array
    {
        $spouses = $p->gender === 'm' ? $p->marriagesAsHusband->map->wife : $p->marriagesAsWife->map->husband;

        return [
            'id' => $p->id, 'kind' => 'person', 'name' => $p->shownName($user), 'code' => $p->code, 'link' => $p->code, 'g' => $p->gender, 'living' => $p->is_living, 'years' => $p->years(),
            'ok' => $p->isVerified(), 'url' => route('people.show', ['id' => $p->id], false),
            'spouses' => $spouses->filter()->map(fn (Person $s) => $s->nameOpenTo($user) ? $s->name : ($s->fatherName() ? __('Daughter of :name', ['name' => $s->fatherName()]) : __('Wife')))->values()->all(),
            'load' => isset($more[$p->id]) ? route('tree.data', ['id' => $p->id], false) : null,
            'more' => isset($more[$p->id]),
            'children' => ($byParent[$p->id] ?? collect())->map(fn (Person $c) => $this->node($c, $byParent, $more, $user))->values()->all(),
        ];
    }
}
