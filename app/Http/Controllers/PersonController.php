<?php

namespace App\Http\Controllers;

use App\Exceptions\UserError;
use App\Models\Clan;
use App\Models\Family;
use App\Models\Marriage;
use App\Models\Person;
use App\Models\User;
use App\Services\Kinship;
use App\Services\Register;
use App\Support\Names;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PersonController extends Controller
{
    /** What a new person can be to someone who is in the tree already. */
    private const LINKS = ['father', 'mother', 'child', 'spouse'];

    public function __construct(private Register $register) {}

    public function index(Request $request): View
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $term = trim((string) $request->query('q'));
        $clan = (int) $request->query('clan');

        $rows = Person::visibleTo($user)->with(['clan', 'family', 'father', 'marriagesAsWife.husband'])
            ->when($term !== '', fn ($q) => $this->matching($q, $term, $user))
            ->when($clan, fn ($q) => $q->whereIn('clan_id', Clan::withUnder($clan)))
            ->when(isset(Person::GENDERS[$request->query('gender')]), fn ($q) => $q->where('gender', $request->query('gender')))
            ->when(isset(Person::EDUCATION[$request->query('education')]), fn ($q) => $q->where('education', $request->query('education')))
            ->when(isset(Person::WORK[$request->query('work')]), fn ($q) => $q->where('work_status', $request->query('work')))
            ->when($request->query('show') === 'helpers', fn ($q) => $q->where('can_help', true)->where('is_living', true))
            ->when($request->query('show') === 'late', fn ($q) => $q->where('is_living', false))
            ->when($request->query('show') === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        $t = fn (array $list) => array_map(fn ($text) => __($text), $list);

        return view('people.index', ['rows' => $rows, 'term' => $term, 'user' => $user, 'filters' => [
            'clan' => [__('Every branch'), Clan::options($user)],
            'gender' => [__('Men and women'), $t(['m' => 'Men', 'f' => 'Women'])],
            'education' => [__('Every education'), $t(Person::EDUCATION)],
            'work' => [__('Every work'), $t(Person::WORK)],
            'show' => [__('Everyone'), $t(['helpers' => 'Offer their skill', 'late' => 'Deceased', 'unverified' => 'Not verified'])],
        ]]);
    }

    /** A private name is never found by searching: only its code is. */
    private function matching($query, string $term, User $user)
    {
        return $query->where(fn ($q) => $q->where('code', 'like', '%'.$term.'%')
            ->orWhere(fn ($i) => $i->nameOpenTo($user)->where(fn ($n) => $n->where('name_key', 'like', '%'.Names::key($term).'%')->orWhere('profession', 'like', '%'.$term.'%')->orWhere('skills', 'like', '%'.$term.'%'))));
    }

    /** The choices of a "find a person" box. */
    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('families.manage') || $request->user()->can('users.manage'), 403);
        $user = $request->user();
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        return response()->json(Person::visibleTo($user)->with(['father', 'clan', 'marriagesAsWife.husband'])
            ->when(isset(Person::GENDERS[$request->query('gender')]), fn ($q) => $q->where('gender', $request->query('gender')))
            ->where(fn ($q) => $this->matching($q, $term, $user))->orderBy('name')->limit(15)->get()
            ->map(fn (Person $p) => ['id' => $p->id, 'text' => $this->line($p, $user)])->all());
    }

    private function line(Person $p, User $user): string
    {
        return implode(' · ', array_filter([
            $p->shownName($user).($p->nameOpenTo($user) && $p->fatherName() ? ' '.($p->gender === 'm' ? __('son of') : __('daughter of')).' '.$p->fatherName() : ''),
            $p->years(), $p->clan?->label(), $p->code,
        ]));
    }

    public function create(Request $request): View
    {
        Gate::authorize('families.manage');
        [$family, $of, $link] = $this->context($request);

        return view('people.form', ['person' => null, 'family' => $family, 'of' => $of, 'link' => $link, 'fields' => $this->fields(null, $family, $of, $link, $request->user())]);
    }

    /** Where the new person belongs: to a family, or to someone in the tree. @return array{0: ?Family, 1: ?Person, 2: ?string} */
    private function context(Request $request): array
    {
        $user = $request->user();
        if ($id = (int) $request->query('of')) {
            $link = (string) $request->query('link');
            abort_unless(in_array($link, self::LINKS, true), 404);
            $of = Person::visibleTo($user)->findOrFail($id);
            abort_if(($link === 'father' && $of->father_id) || ($link === 'mother' && $of->mother_id), 404);

            return [null, $of, $link];
        }

        return [Family::visibleTo($user)->with('head')->findOrFail((int) $request->query('family')), null, null];
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $user = $request->user();
        [$family, $of, $link] = $this->context($request);
        $data = $this->validated($request, null, $family, $of, $link);
        $spouse = $data['spouse_id'] ?? null;
        unset($data['spouse_id']);

        if ($of) {
            $data['clan_id'] = $of->clan_id;
            $data['relation'] = in_array($link, ['father', 'mother'], true) ? 'ancestor' : 'other';
            if ($link !== 'child' && $link !== 'spouse') {
                $data['gender'] = $link === 'father' ? 'm' : 'f';
            } elseif ($link === 'spouse') {
                $data['gender'] = $of->gender === 'm' ? 'f' : 'm';
            } else {
                $data[$of->gender === 'm' ? 'father_id' : 'mother_id'] = $of->id;
            }
        } else {
            $data['family_id'] = $family->id;
            $data['clan_id'] = $family->clan_id;
            $data['gender'] = Person::RELATION_GENDER[$data['relation']] ?? $data['gender'];
        }
        if ($data['gender'] === 'm') {
            $data['name_visible'] = true;
        }
        $this->register->checkParents($data, null, $user);
        // a child of the head has the head as father: said now, so a double is found
        if ($family?->head && in_array($data['relation'], ['son', 'daughter'], true)) {
            $box = $family->head->gender === 'm' ? 'father_id' : 'mother_id';
            $data[$box] ??= $family->head->id;
            $this->register->checkParents($data, null, $user);
        }
        $this->register->refuseDoubles($data, $user, $request->boolean('confirm_double'));

        $person = DB::transaction(function () use ($data, $family, $of, $link, $spouse, $user) {
            $person = Person::create($data);
            if ($family) {
                $this->register->join($person, $family);
            } elseif ($link === 'spouse') {
                $this->register->marry($of, $person);
            } elseif ($link !== 'child') {
                $this->register->checkParents([$link.'_id' => $person->id, 'birth_year' => $of->birth_year], $of, $user);
                $of->update([$link.'_id' => $person->id]);
            }
            if ($spouse) {
                $this->register->marry($person, Person::visibleTo($user)->findOrFail($spouse));
            }

            return $person;
        });

        $to = $family ? route('families.show', ['id' => $family->id]) : route('people.show', ['id' => $of->id]);

        return redirect($request->input('next') === 'again' && $family ? route('people.create', ['family' => $family->id]) : $to)
            ->with('success', __(':name saved.', ['name' => $person->shownName($user)]));
    }

    public function show(Request $request): View
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $person = $this->find($request)->load(['clan', 'family', 'father', 'mother.marriagesAsWife.husband', 'creator', 'verifier', 'marriagesAsHusband.wife.father', 'marriagesAsHusband.wife.marriagesAsWife.husband', 'marriagesAsWife.husband']);

        return view('people.show', [
            'person' => $person, 'user' => $user, 'children' => $person->children()->with(['father', 'marriagesAsWife.husband'])->get(),
            'contacts' => $request->session()->pull('contacts_person') === $person->id && $user->can('contacts.view'),
        ]);
    }

    public function edit(Request $request): View
    {
        Gate::authorize('families.manage');
        $person = $this->find($request);
        abort_unless($person->nameOpenTo($request->user()), 403);
        if ($request->user()->can('contacts.view') && $person->phone) {
            audit('viewed contacts', $person);
        }

        return view('people.form', ['person' => $person, 'family' => $person->family, 'of' => null, 'link' => null, 'fields' => $this->fields($person, $person->family, null, null, $request->user())]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $user = $request->user();
        $person = $this->find($request);
        abort_unless($person->nameOpenTo($user), 403);
        $data = $this->validated($request, $person, $person->family, null, null);
        unset($data['spouse_id']);

        // another family: written by its code
        $code = array_key_exists('family_code', $data) ? strtoupper(trim((string) $data['family_code'])) : (string) $person->family?->code;
        unset($data['family_code']);
        if ($code !== (string) $person->family?->code) {
            if ($person->family && $person->family->head_id === $person->id) {
                throw new UserError(__('Choose another head for this family first.'));
            }
            $new = $code === '' ? null : Family::visibleTo($user)->where('code', $code)->first();
            if ($code !== '' && ! $new) {
                throw \Illuminate\Validation\ValidationException::withMessages(['family_code' => __('There is no family with this code.')]);
            }
            $data['family_id'] = $new?->id;
            $data['clan_id'] = $new?->clan_id ?? $person->clan_id;
        }
        if ($person->family && $person->family->head_id === $person->id) {
            $data['relation'] = 'head';
            if (! $data['is_living']) {
                throw new UserError(__('Choose another head for this family first.'));
            }
        }
        if ($data['gender'] !== $person->gender && ($person->children()->exists() || $person->marriages()->exists())) {
            throw new UserError(__('Man or woman cannot be changed: this person has children or a marriage in the tree.'));
        }
        if ($data['gender'] === 'm') {
            $data['name_visible'] = true;
        }
        $this->register->checkParents($data + $person->only(['father_id', 'mother_id', 'birth_year']), $person, $user);
        if (! empty($data['birth_year']) && ($first = $person->children()->whereNotNull('birth_year')->min('birth_year')) && $first - $data['birth_year'] < 10) {
            throw \Illuminate\Validation\ValidationException::withMessages(['birth_year' => __('A child of this person was born before or too soon after this year.')]);
        }
        DB::transaction(fn () => $person->update($data));

        return redirect()->route('people.show', ['id' => $person->id])->with('success', __(':name saved.', ['name' => $person->shownName($user)]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $person = $this->find($request);
        if ($person->family && $person->family->head_id === $person->id) {
            throw new UserError(__('Choose another head for this family first.'));
        }
        if ($person->children()->exists()) {
            throw new UserError(__('This person has children in the tree. If he or she has died, write that instead of deleting.'));
        }
        $family = $person->family_id;
        DB::transaction(function () use ($person) {
            Marriage::where('husband_id', $person->id)->orWhere('wife_id', $person->id)->get()->each->delete();
            $person->delete();
        });

        return ($family ? redirect()->route('families.show', ['id' => $family]) : redirect()->route('people.index'))->with('success', __('The person is deleted.'));
    }

    public function contacts(Request $request): RedirectResponse
    {
        Gate::authorize('contacts.view');
        Gate::authorize('families.view');
        $person = $this->find($request);
        audit('viewed contacts', $person);

        return redirect()->route('people.show', ['id' => $person->id])->with('contacts_person', $person->id);
    }

    public function verify(Request $request): RedirectResponse
    {
        $person = $this->find($request);
        if (! $person->mayBeVerifiedBy($request->user())) {
            throw new UserError(__('Someone other than the writer has to verify this.'));
        }
        $person->forceFill(['verified_by' => $request->user()->id, 'verified_at' => now()])->saveQuietly();
        audit('verified', $person);

        return back()->with('success', __(':name is verified.', ['name' => $person->code]));
    }

    /** Join two people who are both in the register already. */
    public function marry(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $user = $request->user();
        $person = $this->find($request);
        $data = $request->validate(['spouse_id' => ['required', 'integer'], 'year' => Register::YEAR, 'wife_tribe' => ['nullable', 'string', 'max:150']], [], ['spouse_id' => __('husband or wife')]);
        $spouse = Person::visibleTo($user)->findOrFail($data['spouse_id']);
        DB::transaction(fn () => $this->register->marry($person, $spouse, store_year($data['year'] ?? null), $data['wife_tribe'] ?? null));

        return back()->with('success', __('Marriage saved.'));
    }

    public function endMarriage(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $person = $this->find($request);
        $marriage = Marriage::where(fn ($q) => $q->where('husband_id', $person->id)->orWhere('wife_id', $person->id))->findOrFail($request->route('marriage'));
        $request->input('do') === 'remove' ? $marriage->delete() : $marriage->update(['ended' => ! $marriage->ended]);

        return back()->with('success', __('Marriage saved.'));
    }

    private function find(Request $request): Person
    {
        return Person::visibleTo($request->user())->findOrFail($request->route('id'));
    }

    private function validated(Request $request, ?Person $person, ?Family $family, ?Person $of, ?string $link): array
    {
        $fields = collect($this->fields($person, $family, $of, $link, $request->user()))->where('type', '!=', 'heading')->keyBy('name');
        $data = $request->validate($fields->map(fn (array $f) => $f['rules'] ?? ['nullable'])->all(), [], $fields->map(fn (array $f) => mb_strtolower(__($f['label'])))->all());
        foreach ($fields->where('type', 'checkbox')->keys() as $name) {
            $data[$name] = $request->boolean($name);
        }
        $data['is_living'] = ! $request->boolean('has_died');
        unset($data['has_died']);
        if ($data['is_living']) {
            $data['death_year'] = null;
        }

        return $this->register->clean($data);
    }

    /** @return list<array<string, mixed>> */
    private function fields(?Person $person, ?Family $family, ?Person $of, ?string $link, User $user): array
    {
        $t = fn (array $list) => array_map(fn ($text) => __($text), $list);
        $isHead = $person && $family?->head_id === $person->id;
        $fields = [];
        if (! $of && ! $isHead) {
            $relations = $t(array_diff_key(Person::RELATIONS, $family ? ['head' => 1, 'ancestor' => 1] : ['head' => 1]));
            $fields[] = ['name' => 'relation', 'label' => 'Relation to the head of the family', 'type' => 'select', 'default' => 'son', 'options' => $relations, 'rules' => ['required', Rule::in(array_keys($relations))]];
        }
        $fields[] = ['name' => 'name', 'label' => 'Name', 'rules' => ['required', 'string', 'max:150']];
        if (! $of || $link === 'child') {
            $fields[] = ['name' => 'gender', 'label' => 'Man or woman', 'type' => 'select', 'default' => 'm', 'options' => $t(Person::GENDERS), 'rules' => ['required', Rule::in(['m', 'f'])]];
        }
        $fields[] = ['name' => 'birth_year', 'label' => 'Year of birth', 'type' => 'number', 'virtual' => true, 'value' => fmt_year($person?->birth_year), 'rules' => Register::YEAR, 'help' => 'About is enough, for example 1360'];
        $fields[] = ['name' => 'name_visible', 'label' => 'A woman agrees that her name is shown', 'type' => 'checkbox', 'default' => false, 'help' => 'If not, the system writes "Wife of ..." or "Daughter of ...".'];
        $died = $person ? ! $person->is_living : in_array($link, ['father', 'mother'], true) && ! $of?->is_living;
        $fields[] = ['name' => 'has_died', 'label' => 'Has died', 'type' => 'checkbox', 'virtual' => true, 'default' => $died];
        $fields[] = ['name' => 'death_year', 'label' => 'Year of death', 'type' => 'number', 'virtual' => true, 'value' => fmt_year($person?->death_year), 'rules' => Register::YEAR];

        $fields[] = ['name' => 'h2', 'type' => 'heading', 'label' => 'In the family tree', 'icon' => 'sitemap', 'help' => 'Choose the father and mother when they are in the register. If the father is not, write his name.'];
        $fatherIsSet = $of && $link === 'child' && $of->gender === 'm';
        $motherIsSet = $of && $link === 'child' && $of->gender === 'f';
        if (! $fatherIsSet) {
            $fields[] = ['name' => 'father_id', 'label' => 'Father', 'type' => 'person', 'gender' => 'm', 'rules' => ['nullable', 'integer']];
            $fields[] = ['name' => 'father_name', 'label' => "Father's name", 'rules' => ['nullable', 'string', 'max:150']];
        }
        if (! $motherIsSet) {
            $fields[] = ['name' => 'mother_id', 'label' => 'Mother', 'type' => 'person', 'gender' => 'f', 'rules' => ['nullable', 'integer']];
        }
        $fields[] = ['name' => 'grandfather_name', 'label' => "Grandfather's name", 'rules' => ['nullable', 'string', 'max:150']];
        if (! $person && ! $of) {
            $fields[] = ['name' => 'spouse_id', 'label' => 'Husband or wife', 'type' => 'person', 'rules' => ['nullable', 'integer'], 'help' => "For a son's wife: choose the son. The wife of the head needs nothing here."];
        }

        $fields[] = ['name' => 'h3', 'type' => 'heading', 'label' => 'Education and work', 'icon' => 'user-tie'];
        $fields[] = ['name' => 'marital_status', 'label' => 'Marriage', 'type' => 'select', 'options' => $t(Person::MARITAL), 'rules' => ['nullable', Rule::in(array_keys(Person::MARITAL))]];
        $fields[] = ['name' => 'education', 'label' => 'Education', 'type' => 'select', 'options' => $t(Person::EDUCATION), 'rules' => ['nullable', Rule::in(array_keys(Person::EDUCATION))]];
        $fields[] = ['name' => 'work_status', 'label' => 'Work now', 'type' => 'select', 'options' => $t(Person::WORK), 'rules' => ['nullable', Rule::in(array_keys(Person::WORK))]];
        $fields[] = ['name' => 'profession', 'label' => 'Profession', 'rules' => ['nullable', 'string', 'max:150'], 'help' => 'For example: teacher, driver, tailor'];
        $fields[] = ['name' => 'skills', 'label' => 'Skills and languages', 'rules' => ['nullable', 'string', 'max:255']];
        $fields[] = ['name' => 'can_help', 'label' => 'Offers this skill to the community', 'type' => 'checkbox'];

        $fields[] = ['name' => 'h4', 'type' => 'heading', 'label' => 'Lives away from the family', 'icon' => 'globe', 'help' => 'Leave empty when he or she lives with the family.'];
        $fields[] = ['name' => 'country', 'label' => 'Country', 'type' => 'select', 'search' => true, 'options' => collect(config('places.countries'))->mapWithKeys(fn ($c) => [$c => __($c)])->all(), 'rules' => ['nullable', Rule::in(config('places.countries'))]];
        $fields[] = ['name' => 'province', 'label' => 'Province or city', 'rules' => ['nullable', 'string', 'max:100']];

        if ($person) {
            $fields[] = ['name' => 'family_code', 'label' => 'Family code', 'virtual' => true, 'value' => $person->family?->code, 'rules' => ['nullable', 'string', 'max:20'], 'help' => 'To move this person to another family, write its code (F-00012).'];
        }
        $fields[] = ['name' => 'told_by', 'label' => 'Who told us this', 'rules' => ['nullable', 'string', 'max:150']];
        if ($user->can('contacts.view')) {
            $fields[] = ['name' => 'phone', 'label' => 'Phone (private)', 'type' => 'tel', 'rules' => ['nullable', 'string', 'max:50']];
            $fields[] = ['name' => 'notes', 'label' => 'Private note', 'type' => 'textarea', 'col' => 12, 'rules' => ['nullable', 'string', 'max:2000']];
        }

        return $fields;
    }
}
