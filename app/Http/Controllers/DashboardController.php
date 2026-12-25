<?php

namespace App\Http\Controllers;

use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use App\Models\User;
use App\Services\Waiting;
use App\Support\Need;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The community in numbers. Field staff see only what waits for them. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $waiting = $this->waiting($user);
        if (! $user->can('families.view')) {
            return view('dashboard', ['user' => $user, 'waiting' => $waiting, 'figures' => null]);
        }

        $clan = (int) $request->query('clan');
        $clans = Clan::options($user);
        $clan = isset($clans[$clan]) ? $clan : 0;
        $only = fn (Builder $q) => $q->visibleTo($user)->when($clan, fn ($i) => $i->whereIn('clan_id', Clan::withUnder($clan)));
        $families = fn () => $only(Family::query());
        // members of today's families; ancestors who only stand in the tree are not counted
        $people = fn () => $only(Person::query())->where('is_living', true);
        $adultFrom = now()->year - 18;

        $sum = $people()->toBase()->selectRaw("count(*) as n, sum(case when gender='m' then 1 else 0 end) as men, sum(case when gender='f' then 1 else 0 end) as women,
            sum(case when birth_year > ? then 1 else 0 end) as children, sum(case when birth_year is null then 1 else 0 end) as ageless, sum(case when can_help then 1 else 0 end) as helpers, sum(case when verified_at is not null then 1 else 0 end) as verified", [$adultFrom])->first();
        $orphans = $people()->where('birth_year', '>', $adultFrom)->whereHas('father', fn ($q) => $q->where('is_living', false))->count();

        // one level at a time: the branches under the chosen one, each with everything below it; a press goes one level down
        $tree = Clan::tree($user);
        $counts = $families()->toBase()->selectRaw('clan_id, count(*) as n')->groupBy('clan_id')->pluck('n', 'clan_id');
        $here = $clan ?: ($user->clan_id ?: null);
        $byClan = [];
        $down = [];
        foreach ($tree as $id => $row) {
            if ($here ? ($row['clan']->parent_id === $here && $id !== $here) : $row['depth'] === 0) {
                if ($n = (int) $counts->only($row['ids'])->sum()) {
                    $byClan[$row['clan']->label()] = $n + ($byClan[$row['clan']->label()] ?? 0);
                    $down[$row['clan']->label()] = route('dashboard', ['clan' => $id]);
                }
            }
        }
        if ($here && ($n = (int) ($counts[$here] ?? 0))) {
            $byClan[$byClan ? __('Directly in :name', ['name' => $tree[$here]['clan']->label()]) : $tree[$here]['clan']->label()] = $n;
        }

        $needs = null;
        if ($user->can('needs.view')) {
            $needs = array_fill_keys([...array_keys(Need::LEVELS), 'unknown'], 0);
            foreach ($families()->toBase()->selectRaw("case when need_level is null or need_expires_on < ? then 'unknown' else need_level end as l, count(*) as n", [today_iso()])->groupBy('l')->pluck('n', 'l') as $level => $n) {
                $needs[$level] = (int) $n;
            }
        }

        return view('dashboard', [
            'user' => $user, 'waiting' => $waiting, 'clans' => $clans, 'clan' => $clan, 'above' => $clan && $tree[$clan]['depth'] > 0 ? $tree[$clan]['clan']->parent_id : null, 'needs' => $needs,
            'figures' => [
                'families' => $families()->count(), 'people' => (int) $sum->n, 'men' => (int) $sum->men, 'women' => (int) $sum->women, 'children' => (int) $sum->children,
                'ageless' => (int) $sum->ageless, 'orphans' => $orphans, 'helpers' => (int) $sum->helpers, 'verified' => (int) $sum->verified,
                'abroad' => (clone $people())->where(fn ($q) => $q->where(fn ($i) => $i->whereNotNull('country')->where('country', '!=', 'Afghanistan'))
                    ->orWhere(fn ($i) => $i->whereNull('country')->whereHas('family', fn ($f) => $f->where('country', '!=', 'Afghanistan'))))->count(),
            ],
            'charts' => [
                ['Families by branch', 'clan', $this->top($byClan), $down],
                ['Families by province', 'province', $this->top($families()->where('country', 'Afghanistan')->toBase()->selectRaw("coalesce(province, '') as p, count(*) as n")->groupBy('p')->pluck('n', 'p')->mapWithKeys(fn ($n, $p) => [$p === '' ? __('Not written') : __($p) => $n]))],
                ['Families by country', 'country', $this->top($families()->toBase()->selectRaw('country, count(*) as n')->groupBy('country')->pluck('n', 'country')->mapWithKeys(fn ($n, $c) => [__($c) => $n]))],
                ['Education of adults', 'education', $this->ordered($people()->where('birth_year', '<=', $adultFrom), 'education', Person::EDUCATION)],
                ['Work of adults', 'work', $this->ordered($people()->where('birth_year', '<=', $adultFrom), 'work_status', Person::WORK)],
            ],
        ]);
    }

    /** The biggest first; after nine, "Others". */
    private function top($counts): array
    {
        $counts = collect($counts)->map(fn ($n) => (int) $n)->sortDesc();
        if ($counts->count() > 10) {
            $rest = $counts->slice(9)->sum();
            $counts = $counts->take(9)->put(__('Others'), $rest);
        }

        return $counts->all();
    }

    /** In the order of the list (from no school to doctorate), not by size. */
    private function ordered(Builder $query, string $column, array $list): array
    {
        $counts = $query->toBase()->select($column, DB::raw('count(*) as n'))->groupBy($column)->pluck('n', $column);
        $out = [];
        foreach ($list as $key => $label) {
            if (! empty($counts[$key])) {
                $out[__($label)] = (int) $counts[$key];
            }
        }
        if (! empty($counts[''])) {
            $out[__('Not written')] = (int) $counts[''];
        }

        return $out;
    }

    private function waiting(User $user): array
    {
        return array_values(array_filter([
            ['Records to verify', Waiting::verify($user), route('verify.index'), 'warning'],
            ['Families to visit', Waiting::visits($user), route('visits.index'), 'danger'],
            ['Decisions for the shura', Waiting::decisions($user), route('checks.index', ['status' => 'deciding']), 'danger'],
        ], fn (array $row) => $row[1] > 0));
    }
}
