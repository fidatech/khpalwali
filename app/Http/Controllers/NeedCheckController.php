<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\NeedCheck;
use App\Models\NeedVisit;
use App\Services\NeedChecks;
use App\Services\Waiting;
use App\Support\Need;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Checks of the need of families: opening them, reading them, and the decision of the shura. */
class NeedCheckController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('needs.view');
        $user = $request->user();
        $status = $request->query('status');

        return view('needs.index', [
            'rows' => $this->visible($request)->with(['family.clan', 'family.head.marriagesAsWife.husband', 'visits.user'])
                ->when(isset(NeedCheck::STATUSES[$status]), fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(per_page(25))->withQueryString(),
            'status' => $status,
            'mine' => $user->can('decisions.manage') ? Waiting::decidable($user)->pluck('id')->all() : [],
            // families whose level is too old, or that were never checked
            'due' => $user->can('needs.manage') ? Family::visibleTo($user)->whereNotNull('need_level')->whereDate('need_expires_on', '<', today_iso())->whereDoesntHave('checks', fn ($q) => $q->whereIn('status', [NeedCheck::OPEN, NeedCheck::DECIDING]))->count() : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('needs.manage');
        $family = Family::visibleTo($request->user())->findOrFail($request->route('id'));
        $data = $request->validate(['visitors' => ['required', 'array', 'size:2'], 'visitors.*' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500']], [], ['visitors.0' => __('first visitor'), 'visitors.1' => __('second visitor')]);
        $check = NeedChecks::open($family, $data['visitors'], $request->user(), $data['reason'] ?? null);

        return redirect()->route('checks.show', ['id' => $check->id])->with('success', __('The check is open. Both visitors have been told.'));
    }

    public function show(Request $request): View
    {
        Gate::authorize('needs.view');
        $check = $this->visible($request)->with(['family.clan', 'family.head.marriagesAsWife.husband', 'visits.user', 'opener', 'decider'])->findOrFail($request->route('id'));
        $user = $request->user();

        return view('needs.show', [
            'check' => $check, 'user' => $user,
            // nobody reads one report while the other is still out
            'open' => $check->visits->whereNull('submitted_at')->isEmpty(),
            'mayDecide' => $check->status === NeedCheck::DECIDING && $user->can('decisions.manage') && Waiting::decidable($user)->whereKey($check->id)->exists(),
            'perPerson' => (float) setting('need_per_person', '3000'),
        ]);
    }

    public function decide(Request $request): RedirectResponse
    {
        Gate::authorize('decisions.manage');
        $check = $this->visible($request)->findOrFail($request->route('id'));
        $data = $request->validate(['level' => ['required', Rule::in(array_keys(Need::LEVELS))], 'note' => ['required', 'string', 'max:1000']], [], ['note' => __('reason')]);
        NeedChecks::decide($check, $data['level'], $data['note'], $request->user());

        return redirect()->route('checks.show', ['id' => $check->id])->with('success', __('The decision is saved.'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        Gate::authorize('needs.manage');
        $check = $this->visible($request)->findOrFail($request->route('id'));
        NeedChecks::cancel($check);

        return redirect()->route('checks.show', ['id' => $check->id])->with('success', __('The check is cancelled.'));
    }

    /* ----------------------------------------------------------- the visitor */

    public function visits(Request $request): View
    {
        Gate::authorize('visits.manage');

        return view('needs.visits', ['rows' => NeedVisit::where('user_id', $request->user()->id)->with(['check.family.clan', 'check.family.head'])->orderByRaw('submitted_at is not null')->latest('id')->paginate(per_page(25))]);
    }

    /** A visitor opens a family only while his visit is waiting. */
    private function visit(Request $request): NeedVisit
    {
        Gate::authorize('visits.manage');

        return NeedVisit::where('user_id', $request->user()->id)->whereNull('submitted_at')->whereHas('check', fn ($q) => $q->where('status', NeedCheck::OPEN))
            ->with(['check.family.clan', 'check.family.head.marriagesAsWife.husband'])->findOrFail($request->route('id'));
    }

    public function visitForm(Request $request): View
    {
        $visit = $this->visit($request);
        $contacts = $request->session()->pull('contacts_visit') === $visit->id;

        return view('needs.visit', ['visit' => $visit, 'family' => $visit->check->family, 'contacts' => $contacts, 'count' => $visit->check->family->members()->where('is_living', true)->count()]);
    }

    public function visitContacts(Request $request): RedirectResponse
    {
        $visit = $this->visit($request);
        audit('viewed contacts', $visit->check->family, $visit->check->family->code.' (visit)');

        return redirect()->route('visits.show', ['id' => $visit->id])->with('contacts_visit', $visit->id);
    }

    public function visitStore(Request $request): RedirectResponse
    {
        $visit = $this->visit($request);
        $data = $request->validate([
            'visited_on' => ['required', 'date', 'before_or_equal:today'],
            'members' => ['required', 'integer', 'between:1,100'],
            'earners' => ['required', 'integer', 'min:0', 'lte:members'],
            'income' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'orphans' => ['required', 'integer', 'min:0', 'lte:members'],
            'ill' => ['required', 'integer', 'min:0', 'lte:members'],
            'debt' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'housing' => ['required', Rule::in(array_keys(Need::HOUSING))],
            'food' => ['required', Rule::in(array_keys(Need::FOOD))],
            'note' => ['nullable', 'string', 'max:2000'],
            'not_relative' => ['accepted'],
        ], [], ['visited_on' => __('day of the visit'), 'members' => __('people in the house'), 'earners' => __('people who earn'), 'income' => __('income of the family in a month'), 'not_relative' => __('declaration')]);
        $day = $data['visited_on'];
        unset($data['visited_on'], $data['not_relative']);
        NeedChecks::submit($visit, $data + ['widow' => $request->boolean('widow')], $day);

        return redirect()->route('visits.index')->with('success', __('Thank you. Your report is sent and cannot be changed.'));
    }

    private function visible(Request $request)
    {
        return NeedCheck::whereHas('family', fn ($q) => $q->visibleTo($request->user()));
    }
}
