<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Family;
use App\Models\NeedCheck;
use App\Models\NeedVisit;
use App\Models\Notice;
use App\Models\User;
use App\Support\Need;
use Illuminate\Support\Facades\DB;

/**
 * The rules of a need check, in one place:
 *   the one who opens it is not a visitor; the two visitors are two people, and not near relatives of the family;
 *   neither sees what the other wrote before both have sent theirs;
 *   the same level twice finishes it; two different levels go to the shura, to someone who took no part.
 */
class NeedChecks
{
    /** @param list<int> $visitors */
    public static function open(Family $family, array $visitors, User $opener, ?string $reason): NeedCheck
    {
        $visitors = array_values(array_unique(array_map('intval', $visitors)));
        if (count($visitors) !== 2) {
            throw new UserError(__('Choose two different visitors.'));
        }
        if (in_array($opener->id, $visitors, true)) {
            throw new UserError(__('Whoever opens the check cannot be one of the visitors.'));
        }

        return DB::transaction(function () use ($family, $visitors, $opener, $reason) {
            Family::whereKey($family->id)->lockForUpdate()->first();
            if ($family->checks()->whereIn('status', [NeedCheck::OPEN, NeedCheck::DECIDING])->exists()) {
                throw new UserError(__('A check of this family is already under way.'));
            }
            $people = User::whereIn('id', $visitors)->get();
            if ($people->count() !== 2) {
                throw new UserError(__('Choose two different visitors.'));
            }
            foreach ($people as $visitor) {
                self::mustBeFit($visitor, $family);
            }
            $check = $family->checks()->create(['opened_by' => $opener->id, 'reason' => $reason]);
            foreach ($visitors as $id) {
                $check->visits()->create(['user_id' => $id]);
                Notice::send($id, __('A family waits for your visit'), $family->code, route('visits.index', [], false));
            }

            return $check;
        });
    }

    private static function mustBeFit(User $visitor, Family $family): void
    {
        if (! $visitor->is_active || ! $visitor->can('visits.manage')) {
            throw new UserError(__(':name may not make visits.', ['name' => $visitor->name]));
        }
        if (Kinship::isNear($visitor->person_id, $family)) {
            throw new UserError(__(':name is a near relative of this family and cannot check it.', ['name' => $visitor->name]));
        }
    }

    public static function submit(NeedVisit $visit, array $answers, string $visitedOn): NeedVisit
    {
        return DB::transaction(function () use ($visit, $answers, $visitedOn) {
            $check = NeedCheck::whereKey($visit->need_check_id)->lockForUpdate()->firstOrFail();
            $visit->refresh();
            if ($check->status !== NeedCheck::OPEN || $visit->submitted_at) {
                throw new UserError(__('This visit is already closed.'));
            }
            self::mustBeFit($visit->user, $check->family);

            $score = array_sum(Need::points($answers, (float) setting('need_per_person', '3000')));
            $visit->update(['answers' => $answers, 'score' => $score, 'level' => Need::level($score), 'visited_on' => $visitedOn, 'submitted_at' => now()]);
            audit('visited', $check);

            $visits = $check->visits()->get();
            if ($visits->whereNull('submitted_at')->isEmpty()) {
                $visits->pluck('level')->unique()->count() === 1
                    ? self::finish($check, $visits->first()->level)
                    : self::ask($check);
            }

            return $visit;
        });
    }

    private static function ask(NeedCheck $check): void
    {
        $check->update(['status' => NeedCheck::DECIDING]);
        foreach (User::where('is_active', true)->get() as $user) {
            if ($user->can('decisions.manage') && $user->mayOpenClan($check->family->clan_id) && $user->id !== $check->opened_by && ! $check->visits->contains('user_id', $user->id)) {
                Notice::send($user->id, __('Two visitors disagree about a family'), $check->family->code, route('checks.show', ['id' => $check->id], false));
            }
        }
    }

    public static function decide(NeedCheck $check, string $level, string $note, User $user): void
    {
        DB::transaction(function () use ($check, $level, $note, $user) {
            $check = NeedCheck::whereKey($check->id)->lockForUpdate()->firstOrFail();
            if ($check->status !== NeedCheck::DECIDING) {
                throw new UserError(__('This check does not wait for a decision.'));
            }
            if ($check->opened_by === $user->id || $check->visits()->where('user_id', $user->id)->exists()) {
                throw new UserError(__('You took part in this check, so someone else of the shura has to decide.'));
            }
            if (Kinship::isNear($user->person_id, $check->family)) {
                throw new UserError(__(':name is a near relative of this family and cannot check it.', ['name' => $user->name]));
            }
            $check->fill(['decided_by' => $user->id, 'decision_note' => $note]);
            self::finish($check, $level);
        });
    }

    private static function finish(NeedCheck $check, string $level): void
    {
        $expires = now()->addMonths((int) setting('recheck_months', '6'))->toDateString();
        $check->fill(['status' => NeedCheck::DONE, 'level' => $level, 'finished_at' => now(), 'expires_on' => $expires])->save();
        $check->family->update(['need_level' => $level, 'need_expires_on' => $expires]);
        Notice::send($check->opened_by, __('A need check is finished'), $check->family->code.': '.__(Need::LEVELS[$level]), route('checks.show', ['id' => $check->id], false));
    }

    public static function cancel(NeedCheck $check): void
    {
        if (! $check->isRunning()) {
            throw new UserError(__('This check is already closed.'));
        }
        $check->update(['status' => NeedCheck::CANCELLED, 'finished_at' => now()]);
    }
}
