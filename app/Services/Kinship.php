<?php

namespace App\Services;

use App\Models\Family;
use App\Models\Marriage;
use App\Models\Person;

/** Who is related to whom, as far as the register knows. */
class Kinship
{
    /** Steps that count as a near relative: parent, child, brother, grandparent, uncle, and the same through marriage. */
    public const NEAR = 3;

    public static function isNear(?int $personId, Family $family, int $steps = self::NEAR): bool
    {
        if (! $personId) {
            return false;
        }
        $members = $family->members()->pluck('id')->all();
        $seen = [$personId => true];
        $level = [$personId];
        for ($i = 0; $i <= $steps; $i++) {
            if (array_intersect($level, $members)) {
                return true;
            }
            $next = [];
            foreach (Person::whereIn('id', $level)->get(['id', 'father_id', 'mother_id']) as $p) {
                array_push($next, $p->father_id, $p->mother_id);
            }
            array_push($next, ...Person::whereIn('father_id', $level)->orWhereIn('mother_id', $level)->pluck('id')->all());
            foreach (Marriage::whereIn('husband_id', $level)->orWhereIn('wife_id', $level)->get() as $m) {
                array_push($next, $m->husband_id, $m->wife_id);
            }
            $level = [];
            foreach (array_filter($next) as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $level[] = $id;
                }
            }
            if (! $level) {
                return false;
            }
        }

        return false;
    }

    /** Is $ancestorId an ancestor of $personId (or the same person)? Stops a circle in the tree. */
    public static function isAncestor(int $ancestorId, int $personId): bool
    {
        $level = [$personId];
        $seen = [];
        while ($level) {
            if (in_array($ancestorId, $level, true)) {
                return true;
            }
            array_push($seen, ...$level);
            $level = Person::whereIn('id', $level)->get(['father_id', 'mother_id'])
                ->flatMap(fn (Person $p) => [$p->father_id, $p->mother_id])->filter()->unique()->diff($seen)->values()->all();
        }

        return false;
    }
}
