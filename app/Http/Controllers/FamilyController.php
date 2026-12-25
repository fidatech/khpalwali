<?php

namespace App\Http\Controllers;

use App\Exceptions\UserError;
use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use App\Models\User;
use App\Services\Register;
use App\Support\Names;
use App\Support\Need;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FamilyController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $seeNeed = $user->can('needs.view');
        $term = trim((string) $request->query('q'));
        $clan = (int) $request->query('clan');
        $need = $seeNeed ? $request->query('need') : null;

        $rows = Family::visibleTo($user)->with(['clan', 'head.father', 'head.marriagesAsWife.husband'])->withCount('members')
            ->when($term !== '', fn ($q) => $q->where(fn ($i) => $i->where('code', 'like', '%'.$term.'%')
                ->orWhereHas('head', fn ($h) => $h->nameOpenTo($user)->where('name_key', 'like', '%'.Names::key($term).'%'))))
            ->when($clan, fn ($q) => $q->whereIn('clan_id', Clan::withUnder($clan)))
            ->when($request->query('country'), fn ($q, $v) => $q->where('country', $v))
            ->when($request->query('province'), fn ($q, $v) => $q->where('province', $v))
            ->when($request->query('state') === 'verified', fn ($q) => $q->whereNotNull('verified_at'))
            ->when($request->query('state') === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->when($need === 'unknown', fn ($q) => $q->where(fn ($i) => $i->whereNull('need_level')->orWhereDate('need_expires_on', '<', today_iso())))
            ->when(isset(Need::LEVELS[$need]), fn ($q) => $q->where('need_level', $need)->whereDate('need_expires_on', '>=', today_iso()))
            ->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        $places = Family::visibleTo($user);

        return view('families.index', [
            'rows' => $rows, 'term' => $term, 'seeNeed' => $seeNeed,
            'filters' => array_filter([
                'clan' => [__('Every branch'), Clan::options($user)],
                'country' => [__('Every country'), $this->translated((clone $places)->distinct()->orderBy('country')->pluck('country'))],
                'province' => [__('Every province'), $this->translated((clone $places)->whereNotNull('province')->distinct()->orderBy('province')->pluck('province'))],
                'need' => $seeNeed ? [__('Every need'), array_map(fn ($t) => __($t), Need::LEVELS) + ['unknown' => __('Not checked')]] : null,
                'state' => [__('Verified and not verified'), ['verified' => __('Verified'), 'unverified' => __('Not verified')]],
            ]),
        ]);
    }

    private function translated($names): array
    {
        return $names->mapWithKeys(fn (string $n) => [$n => __($n)])->all();
    }

    public function create(Request $request): View
    {
        Gate::authorize('families.manage');

        return view('families.form', ['family' => null, 'fields' => $this->fields(null, $request->user())]);
    }

    public function store(Request $request, Register $register): RedirectResponse
    {
        Gate::authorize('families.manage');
        $user = $request->user();
        $data = $request->validate($this->rules(null, $user), [], $this->labels(null, $user));

        $family = DB::transaction(function () use ($data, $request, $register, $user) {
            $family = Family::create(array_intersect_key($data, array_flip(['clan_id', 'country', 'province', 'district', 'address', 'phone', 'whatsapp', 'notes'])) + ['consent_on' => today_iso()]);

            if (! empty($data['head_id'])) {
                $head = Person::visibleTo($user)->findOrFail($data['head_id']);
                if (! $head->is_living) {
                    throw new UserError(__('The head of a family has to be living.'));
                }
                if ($head->family && $head->family->head_id === $head->id) {
                    throw new UserError(__('This person is already the head of family :code.', ['code' => $head->family->code]));
                }
                $head->update(['family_id' => $family->id, 'clan_id' => $family->clan_id, 'relation' => 'head']);
            } else {
                $person = $register->clean([
                    'name' => $data['head_name'] ?? '', 'gender' => $data['head_gender'], 'father_name' => $data['head_father_name'] ?? null,
                    'grandfather_name' => $data['head_grandfather_name'] ?? null, 'birth_year' => $data['head_birth_year'] ?? null,
                    'name_visible' => $data['head_gender'] === 'm' || $request->boolean('head_name_visible'),
                ]);
                $register->refuseDoubles($person, $user, $request->boolean('confirm_double'));
                $head = Person::create($person + ['family_id' => $family->id, 'clan_id' => $family->clan_id, 'relation' => 'head']);
            }
            $family->forceFill(['head_id' => $head->id])->save();

            return $family;
        });

        return redirect()->route('families.show', ['id' => $family->id])->with('success', __('The family is registered. Now add its members.'));
    }

    public function show(Request $request): View
    {
        Gate::authorize('families.view');
        $user = $request->user();
        $family = $this->find($request)->load(['clan', 'creator', 'verifier']);
        $members = $family->members()->with(['father', 'mother', 'marriagesAsWife.husband', 'verifier'])->get()
            ->sortBy(fn (Person $p) => [$p->id === $family->head_id ? 0 : 1, array_search($p->relation, array_keys(Person::RELATIONS), true), $p->birth_year ?? 9999])->values();
        $family->setRelation('head', $members->firstWhere('id', $family->head_id) ?? $family->head);

        $contacts = $request->session()->pull('contacts_open') === $family->id && $user->can('contacts.view');

        return view('families.show', [
            'family' => $family, 'members' => $members, 'user' => $user, 'contacts' => $contacts,
            'checks' => $user->can('needs.view') ? $family->checks()->with('visits.user')->latest('id')->limit(5)->get() : null,
            'visitors' => $user->can('needs.manage') ? User::where('is_active', true)->whereKeyNot($user->id)->orderBy('name')->get()->filter(fn (User $u) => $u->can('visits.manage'))->values() : collect(),
        ]);
    }

    public function edit(Request $request): View
    {
        Gate::authorize('families.manage');
        $family = $this->find($request);
        if ($request->user()->can('contacts.view')) {
            audit('viewed contacts', $family, $family->code);
        }

        return view('families.form', ['family' => $family, 'fields' => $this->fields($family, $request->user())]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $family = $this->find($request);
        $data = $request->validate($this->rules($family, $request->user()), [], $this->labels($family, $request->user()));

        DB::transaction(function () use ($family, $data) {
            $before = $family->head_id;
            $family->update($data);
            if ((int) $family->head_id !== (int) $before) {
                Person::whereKey($before)->update(['relation' => 'other']);
                Person::whereKey($family->head_id)->update(['relation' => 'head']);
            }
            // the members belong to the branch of their family
            if ($family->wasChanged('clan_id')) {
                $family->members()->get()->each(fn (Person $p) => $p->update(['clan_id' => $family->clan_id]));
            }
        });

        return redirect()->route('families.show', ['id' => $family->id])->with('success', __('Family saved.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('families.manage');
        $family = $this->find($request);
        if ($family->members()->count() > 1) {
            throw new UserError(__('This family still has members. Move or delete them first.'));
        }
        if ($family->checks()->exists()) {
            throw new UserError(__('This family has need checks, so its record is kept.'));
        }
        DB::transaction(function () use ($family) {
            // the person stays in the tree
            $family->members()->get()->each(fn (Person $p) => $p->update(['family_id' => null, 'relation' => 'ancestor']));
            $family->delete();
        });

        return redirect()->route('families.index')->with('success', __('Family deleted. Its head stays in the family tree.'));
    }

    /** Show phone and address once; who looked, and when, goes into the audit log. */
    public function contacts(Request $request): RedirectResponse
    {
        Gate::authorize('contacts.view');
        Gate::authorize('families.view');
        $family = $this->find($request);
        audit('viewed contacts', $family, $family->code);

        return redirect()->route('families.show', ['id' => $family->id])->with('contacts_open', $family->id);
    }

    public function verify(Request $request): RedirectResponse
    {
        $family = $this->find($request);
        if (! $family->mayBeVerifiedBy($request->user())) {
            throw new UserError(__('Someone other than the writer has to verify this.'));
        }
        $family->forceFill(['verified_by' => $request->user()->id, 'verified_at' => now()])->saveQuietly();
        audit('verified', $family, $family->code);

        return back()->with('success', __(':name is verified.', ['name' => $family->code]));
    }

    private function find(Request $request): Family
    {
        return Family::visibleTo($request->user())->findOrFail($request->route('id'));
    }

    /** @return list<array<string, mixed>> */
    private function fields(?Family $family, User $user): array
    {
        $country = old('country', $family?->country ?: 'Afghanistan');
        $provinces = config('places.provinces')[$country] ?? [];
        $names = [];
        foreach (array_merge(...array_values(config('places.provinces'))) as $n) {
            if (($t = __($n)) !== $n) {
                $names[$n] = $t;
            }
        }
        $clans = Clan::options($user);

        $fields = [
            ['name' => 'h1', 'type' => 'heading', 'label' => 'The family', 'icon' => 'house'],
            ['name' => 'clan_id', 'label' => 'Branch', 'type' => 'select', 'search' => true, 'options' => $clans, 'default' => count($clans) === 1 ? array_key_first($clans) : null, 'rules' => ['required', Rule::in(array_keys($clans + ($family ? [$family->clan_id => 1] : [])))]],
        ];
        if ($family) {
            $fields[] = ['name' => 'head_id', 'label' => 'Head of the family', 'type' => 'select',
                'options' => $family->members()->where('is_living', true)->with(['father', 'marriagesAsWife.husband'])->get()->mapWithKeys(fn (Person $p) => [$p->id => $p->shownName($user).' · '.$p->code])->all(),
                'rules' => ['required', Rule::exists('people', 'id')->where('family_id', $family->id)->whereNull('deleted_at')]];
        }
        $fields[] = ['name' => 'country', 'label' => 'Country', 'type' => 'select', 'search' => true, 'default' => 'Afghanistan',
            'options' => collect(config('places.countries'))->mapWithKeys(fn ($c) => [$c => __($c)])->all(), 'rules' => ['required', Rule::in(config('places.countries'))]];
        $fields[] = ['name' => 'province', 'label' => 'Province', 'type' => 'select', 'options' => $this->translated(collect($provinces)),
            'attrs' => ['data-follows' => '#f-country', 'data-choices' => json_encode(config('places.provinces')), 'data-names' => json_encode($names ?: new \stdClass, JSON_UNESCAPED_UNICODE), 'data-value' => (string) old('province', $family?->province), 'data-plain' => '1'],
            'rules' => ['nullable', 'string', 'max:100']];
        $fields[] = ['name' => 'district', 'label' => 'District or city', 'rules' => ['nullable', 'string', 'max:100']];

        if (! $family) {
            $fields[] = ['name' => 'h2', 'type' => 'heading', 'label' => 'Head of the family', 'icon' => 'user', 'help' => 'If he or she is already in the register (a son who has his own home now), choose the person. If not, write the name.'];
            $fields[] = ['name' => 'head_id', 'label' => 'Already in the register', 'type' => 'person', 'col' => 12, 'rules' => ['nullable', 'integer']];
            $fields[] = ['name' => 'head_name', 'label' => 'Name', 'rules' => ['nullable', 'required_without:head_id', 'string', 'max:150']];
            $fields[] = ['name' => 'head_gender', 'label' => 'Man or woman', 'type' => 'select', 'default' => 'm', 'options' => array_map(fn ($t) => __($t), Person::GENDERS), 'rules' => ['required', Rule::in(['m', 'f'])]];
            $fields[] = ['name' => 'head_father_name', 'label' => "Father's name", 'rules' => ['nullable', 'required_without:head_id', 'string', 'max:150']];
            $fields[] = ['name' => 'head_grandfather_name', 'label' => "Grandfather's name", 'rules' => ['nullable', 'string', 'max:150']];
            $fields[] = ['name' => 'head_birth_year', 'label' => 'Year of birth', 'type' => 'number', 'rules' => Register::YEAR, 'help' => 'About is enough, for example 1360'];
            $fields[] = ['name' => 'head_name_visible', 'label' => 'A woman agrees that her name is shown', 'type' => 'checkbox', 'help' => 'If not, the system writes "Wife of ..." or "Daughter of ...".'];
        }
        if ($user->can('contacts.view')) {
            $fields[] = ['name' => 'h3', 'type' => 'heading', 'label' => 'Private: phone and address', 'icon' => 'lock', 'help' => 'Kept encrypted. Every look at them is written in the audit log.'];
            $fields[] = ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'rules' => ['nullable', 'string', 'max:50']];
            $fields[] = ['name' => 'whatsapp', 'label' => 'WhatsApp', 'type' => 'tel', 'rules' => ['nullable', 'string', 'max:50']];
            $fields[] = ['name' => 'address', 'label' => 'Address', 'col' => 12, 'rules' => ['nullable', 'string', 'max:255']];
            $fields[] = ['name' => 'notes', 'label' => 'Private note', 'type' => 'textarea', 'col' => 12, 'rules' => ['nullable', 'string', 'max:2000']];
        }
        if (! $family) {
            $fields[] = ['name' => 'consent', 'label' => 'The head of the family knows about this and agrees to be registered', 'type' => 'checkbox', 'col' => 12, 'rules' => ['accepted']];
        }

        return $fields;
    }

    private function rules(?Family $family, User $user): array
    {
        return collect($this->fields($family, $user))->where('type', '!=', 'heading')->mapWithKeys(fn (array $f) => [$f['name'] => $f['rules'] ?? ['nullable']])->all();
    }

    private function labels(?Family $family, User $user): array
    {
        return collect($this->fields($family, $user))->mapWithKeys(fn (array $f) => [$f['name'] => mb_strtolower(__($f['label']))])->all();
    }
}
