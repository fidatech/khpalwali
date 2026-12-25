<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Family;
use App\Models\Marriage;
use App\Models\Person;
use App\Models\User;
use App\Support\Names;
use Illuminate\Validation\ValidationException;

/** What has to be true of a person in the register, whichever form he comes from. */
class Register
{
    /** A year may be typed as Solar Hijri (1360) or Gregorian (1981). */
    public const YEAR = ['nullable', 'integer', 'between:300,2100'];

    /** A father or mother is at least this much older than the child. */
    private const PARENT_AGE = 10;

    /** Years as they are stored, and years that cannot be are refused. */
    public function clean(array $data): array
    {
        foreach (['birth_year' => 'year of birth', 'death_year' => 'year of death'] as $box => $label) {
            if (array_key_exists($box, $data)) {
                $data[$box] = store_year($data[$box]);
                if ($data[$box] !== null && $data[$box] > now()->year) {
                    throw ValidationException::withMessages([$box => __('The :label is in the future.', ['label' => __($label)])]);
                }
            }
        }
        if (! empty($data['birth_year']) && ! empty($data['death_year']) && $data['death_year'] < $data['birth_year']) {
            throw ValidationException::withMessages(['death_year' => __('The year of death is before the year of birth.')]);
        }

        return $data;
    }

    /** People who look like the same person: same name, same father, and nothing that speaks against it. */
    public function doubles(array $data, ?int $except = null)
    {
        $father = ! empty($data['father_id']) ? Person::whereKey($data['father_id'])->value('name') : ($data['father_name'] ?? null);
        if (! $father) {
            return collect();
        }
        $grand = Names::key($data['grandfather_name'] ?? null);
        $year = $data['birth_year'] ?? null;

        return Person::where('name_key', Names::key($data['name']))->where('father_key', Names::key($father))->where('gender', $data['gender'])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->limit(20)->get()
            ->filter(fn (Person $p) => (! $grand || ! $p->grandfather_name || Names::key($p->grandfather_name) === $grand)
                && (! $year || ! $p->birth_year || abs($p->birth_year - $year) <= 3))->values();
    }

    /** Stop and ask when the person may be in the register already. Only codes are told, never whose family it is. */
    public function refuseDoubles(array $data, User $user, bool $confirmed): void
    {
        if (! $confirmed && ($found = $this->doubles($data))->isNotEmpty()) {
            throw ValidationException::withMessages(['confirm_double' => __('This person may already be in the register: :codes. If it is someone else, tick the box and save again.', ['codes' => $found->pluck('code')->implode(', ')])]);
        }
    }

    /** Father and mother as chosen: the right gender, old enough, and no circle in the tree. */
    public function checkParents(array $data, ?Person $person, User $user): void
    {
        foreach (['father_id' => 'm', 'mother_id' => 'f'] as $box => $gender) {
            if (empty($data[$box])) {
                continue;
            }
            // a parent that was already there may belong to another branch; a new one has to be open to this user
            $parent = $person && (int) $person->{$box} === (int) $data[$box] ? Person::find($data[$box]) : Person::visibleTo($user)->find($data[$box]);
            $problem = match (true) {
                ! $parent => __('This person was not found.'),
                $parent->gender !== $gender => $gender === 'm' ? __('The father has to be a man.') : __('The mother has to be a woman.'),
                $person && Kinship::isAncestor($person->id, $parent->id) => __('This person comes from him or her, so cannot be the parent.'),
                $parent->birth_year && ! empty($data['birth_year']) && $data['birth_year'] - $parent->birth_year < self::PARENT_AGE => __('The parent is too young for this year of birth.'),
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages([$box => $problem]);
            }
        }
    }

    public function marry(Person $a, Person $b, ?int $year = null, ?string $wifeTribe = null): Marriage
    {
        if ($a->gender === $b->gender) {
            throw new UserError(__('A marriage joins a man and a woman.'));
        }
        [$man, $woman] = $a->gender === 'm' ? [$a, $b] : [$b, $a];
        if (Kinship::isAncestor($man->id, $woman->id) || Kinship::isAncestor($woman->id, $man->id)) {
            throw new UserError(__('These two are parent and child in the tree.'));
        }
        $marriage = Marriage::firstOrCreate(['husband_id' => $man->id, 'wife_id' => $woman->id], ['year' => $year, 'wife_tribe' => $wifeTribe]);
        foreach ([$man, $woman] as $p) {
            if (in_array($p->marital_status, [null, 'single'], true)) {
                $p->update(['marital_status' => 'married']);
            }
        }

        return $marriage;
    }

    /** Join a new member to the head of the family in the tree, from the relation that was chosen. */
    public function join(Person $new, Family $family): void
    {
        $head = $family->head;
        if (! $head || $head->is($new)) {
            return;
        }
        $parentBox = $head->gender === 'm' ? 'father_id' : 'mother_id';
        switch ($new->relation) {
            case 'son': case 'daughter':
                if (! $new->{$parentBox}) {
                    $new->update([$parentBox => $head->id]);
                }
                break;
            case 'wife': case 'husband':
                $this->marry($head, $new);
                break;
            case 'father': case 'mother':
                $box = $new->relation.'_id';
                if (! $head->{$box}) {
                    $this->checkParents([$box => $new->id, 'birth_year' => $head->birth_year], $head, auth()->user());
                    $head->update([$box => $new->id]);
                }
                break;
            case 'brother': case 'sister':
                $new->update(['father_id' => $new->father_id ?? $head->father_id, 'mother_id' => $new->mother_id ?? $head->mother_id,
                    'father_name' => $new->father_name ?: $head->father_name, 'grandfather_name' => $new->grandfather_name ?: $head->grandfather_name]);
                break;
        }
    }
}
