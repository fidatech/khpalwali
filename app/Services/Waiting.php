<?php

namespace App\Services;

use App\Models\Family;
use App\Models\NeedCheck;
use App\Models\NeedVisit;
use App\Models\Person;
use App\Models\User;

/** How many things wait for a user: the red numbers of the menu and of the dashboard. */
class Waiting
{
    public static function verify(User $user): int
    {
        return $user->can('verify.manage') ? Family::waitingFor($user)->count() + Person::waitingFor($user)->count() : 0;
    }

    public static function visits(User $user): int
    {
        return $user->can('visits.manage')
            ? NeedVisit::where('user_id', $user->id)->whereNull('submitted_at')->whereHas('check', fn ($q) => $q->where('status', NeedCheck::OPEN))->count() : 0;
    }

    /** Checks he may decide: not the ones he visited or opened himself. */
    public static function decisions(User $user): int
    {
        return $user->can('decisions.manage') ? self::decidable($user)->count() : 0;
    }

    public static function decidable(User $user)
    {
        return NeedCheck::where('status', NeedCheck::DECIDING)
            ->whereHas('family', fn ($q) => $q->visibleTo($user))
            ->where(fn ($q) => $q->whereNull('opened_by')->orWhere('opened_by', '!=', $user->id))
            ->whereDoesntHave('visits', fn ($q) => $q->where('user_id', $user->id));
    }
}
