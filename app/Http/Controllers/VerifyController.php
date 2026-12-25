<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\Person;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** What others have written and this user may verify. His own records are not in the list. */
class VerifyController extends Controller
{
    public function __invoke(Request $request): View
    {
        Gate::authorize('verify.manage');
        $user = $request->user();

        return view('verify.index', [
            'user' => $user,
            'families' => Family::waitingFor($user)->with(['clan', 'head.marriagesAsWife.husband', 'creator'])->withCount('members')->oldest('id')->paginate(per_page(15), ['*'], 'fpage')->withQueryString(),
            'people' => Person::waitingFor($user)->with(['clan', 'family', 'father', 'marriagesAsWife.husband', 'creator'])->oldest('id')->paginate(per_page(25), ['*'], 'ppage')->withQueryString(),
        ]);
    }
}
