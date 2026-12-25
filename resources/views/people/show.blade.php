@php
    $P = \App\Models\Person::class;
    $canEdit = $user->can('families.manage');
    // a relative of a branch this user does not work with is named, not opened
    $link = fn (?\App\Models\Person $p) => ! $p ? '—' : new \Illuminate\Support\HtmlString($user->mayOpenClan($p->clan_id) ? '<a href="'.e(route('people.show', ['id' => $p->id])).'">'.e($p->shownName($user)).'</a>' : e($p->shownName($user)));
    $marriages = $person->gender === 'm' ? $person->marriagesAsHusband : $person->marriagesAsWife;
    $open = $person->nameOpenTo($user);
@endphp
@extends('layouts.app', ['title' => $person->shownName($user)])

@section('content')
<x-page-header :title="$person->shownName($user)" icon="user" :crumbs="[[__('People'), route('people.index')], [$person->code]]">
    <a class="btn btn-outline-soft" href="{{ route('tree.index', ['root' => $person->id]) }}"><x-icon name="sitemap" class="me-1" /> {{ __('Family tree') }}</a>
    @if ($person->mayBeVerifiedBy($user))
        <form method="POST" action="{{ route('people.verify', ['id' => $person->id]) }}">@csrf<button class="btn btn-success" type="submit"><x-icon name="check" class="me-1" /> {{ __('Verify') }}</button></form>
    @endif
    @if ($canEdit && $open)<a class="btn btn-primary" href="{{ route('people.edit', ['id' => $person->id]) }}"><x-icon name="pen" class="me-1" /> {{ __('Edit') }}</a>@endif
</x-page-header>

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('In the family tree') }}</h2></div>
            <div class="card-body">
                <dl class="kfacts">
                    <dt>{{ __('Father') }}</dt><dd>@if ($person->father_id){{ $link($person->father) }}@else{{ $person->father_name ?: '—' }}@if ($canEdit) <a class="btn btn-sm btn-outline-soft ms-1" href="{{ route('people.create', ['of' => $person->id, 'link' => 'father']) }}">{{ __('Add') }}</a>@endif @endif</dd>
                    @if ($person->grandfather_name)<dt>{{ __("Grandfather's name") }}</dt><dd>{{ $person->grandfather_name }}</dd>@endif
                    <dt>{{ __('Mother') }}</dt><dd>@if ($person->mother_id){{ $link($person->mother) }}@else—@if ($canEdit) <a class="btn btn-sm btn-outline-soft ms-1" href="{{ route('people.create', ['of' => $person->id, 'link' => 'mother']) }}">{{ __('Add') }}</a>@endif @endif</dd>
                    <dt>{{ $person->gender === 'm' ? __('Wife') : __('Husband') }}</dt>
                    <dd>
                        @forelse ($marriages as $m)
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span>{{ $link($person->gender === 'm' ? $m->wife : $m->husband) }}@if ($m->year) <span class="text-muted small">{{ fmt_year($m->year) }}</span>@endif @if ($m->wife_tribe)<span class="text-muted small">({{ $m->wife_tribe }})</span>@endif @if ($m->ended)<span class="badge-soft secondary">{{ __('Ended') }}</span>@endif</span>
                                @if ($canEdit)
                                    <form method="POST" action="{{ route('people.marriage', ['id' => $person->id, 'marriage' => $m->id]) }}" data-confirm="{{ __('Remove this marriage from the tree? Do this only when it was written by mistake.') }}" data-confirm-ok="{{ __('Remove') }}">@csrf<input type="hidden" name="do" value="remove"><button class="btn-act is-red" type="submit" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><x-icon name="xmark" /></button></form>
                                @endif
                            </div>
                        @empty
                            —
                        @endforelse
                        @if ($canEdit)<a class="btn btn-sm btn-outline-soft" href="{{ route('people.create', ['of' => $person->id, 'link' => 'spouse']) }}">{{ __('Add') }}</a>@endif
                    </dd>
                    <dt>{{ __('Children') }}</dt>
                    <dd>
                        @forelse ($children as $c)<div>{{ $link($c) }} <span class="text-muted small">{{ $c->years() }}</span></div>@empty — @endforelse
                        @if ($canEdit)<a class="btn btn-sm btn-outline-soft mt-1" href="{{ route('people.create', ['of' => $person->id, 'link' => 'child']) }}">{{ __('Add') }}</a>@endif
                    </dd>
                </dl>
                @if ($canEdit)
                    <details class="mt-2"><summary class="small">{{ __('The husband or wife is already in the register') }}</summary>
                        <form method="POST" action="{{ route('people.marry', ['id' => $person->id]) }}" class="row g-2 mt-1">@csrf
                            <div class="col-12"><x-person-picker name="spouse_id" :gender="$person->gender === 'm' ? 'f' : 'm'" /></div>
                            <div class="col-6"><input class="form-control" name="year" inputmode="numeric" placeholder="{{ __('Year of marriage') }}" aria-label="{{ __('Year of marriage') }}"></div>
                            <div class="col-6"><input class="form-control" name="wife_tribe" maxlength="150" placeholder="{{ __('Tribe of the wife, if another') }}" aria-label="{{ __('Tribe of the wife, if another') }}"></div>
                            <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">{{ __('Save the marriage') }}</button></div>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('About') }}</h2></div>
            <div class="card-body">
                <dl class="kfacts">
                    <dt>{{ __('Code') }}</dt><dd dir="ltr">{{ $person->code }}</dd>
                    <dt>{{ __('Branch') }}</dt><dd>{{ $person->clan?->label() ?? '—' }}</dd>
                    <dt>{{ __('Family') }}</dt><dd>@if ($person->family && $user->mayOpenClan($person->family->clan_id))<a href="{{ route('families.show', ['id' => $person->family_id]) }}" dir="ltr">{{ $person->family->code }}</a> · {{ __($P::RELATIONS[$person->relation] ?? '') }}@else—@endif</dd>
                    <dt>{{ $person->is_living ? __('Born') : __('Lived') }}</dt><dd>{{ $person->years() ?: '—' }}@if ($person->age() !== null) <span class="text-muted">({{ __(':n years', ['n' => $person->age()]) }})</span>@endif</dd>
                    @if ($person->marital_status)<dt>{{ __('Marriage') }}</dt><dd>{{ __($P::MARITAL[$person->marital_status]) }}</dd>@endif
                    <dt>{{ __('Education') }}</dt><dd>{{ $person->education ? __($P::EDUCATION[$person->education]) : '—' }}</dd>
                    <dt>{{ __('Work') }}</dt><dd>{{ implode(' · ', array_filter([$person->profession, $person->work_status ? __($P::WORK[$person->work_status]) : null])) ?: '—' }}</dd>
                    @if ($person->skills)<dt>{{ __('Skills and languages') }}</dt><dd>{{ $person->skills }}@if ($person->can_help) <span class="badge-soft info">{{ __('Offers this skill to the community') }}</span>@endif</dd>@endif
                    @if ($person->country)<dt>{{ __('Lives in') }}</dt><dd>{{ __($person->country) }}@if ($person->province) · {{ __($person->province) }}@endif</dd>@endif
                    @if ($person->told_by)<dt>{{ __('Who told us this') }}</dt><dd>{{ $person->told_by }}</dd>@endif
                    <dt>{{ __('State') }}</dt><dd><x-verified :record="$person" /></dd>
                    <dt>{{ __('Written by') }}</dt><dd>{{ $person->creator?->name ?? '—' }}@if ($person->isVerified()) · {{ __('Verified by') }} {{ $person->verifier?->name }}@endif</dd>
                </dl>
                @can('contacts.view')
                    @if ($contacts)
                        <dl class="kfacts"><dt>{{ __('Phone') }}</dt><dd dir="ltr">{{ $person->phone ?: '—' }}</dd>@if ($person->notes)<dt>{{ __('Private note') }}</dt><dd>{{ $person->notes }}</dd>@endif</dl>
                    @else
                        <form method="POST" action="{{ route('people.contacts', ['id' => $person->id]) }}">@csrf<button class="btn btn-sm btn-outline-soft" type="submit"><x-icon name="lock" class="me-1" /> {{ __('Show phone') }}</button> <span class="small text-muted">{{ __('Written in the audit log') }}</span></form>
                    @endif
                @endcan
            </div>
        </div>
        @if ($canEdit && $open && $children->isEmpty() && $person->family?->head_id !== $person->id)
            <form method="POST" action="{{ route('people.destroy', ['id' => $person->id]) }}" data-confirm="{{ __('Delete this person? Do this only when the record was a mistake.') }}" data-confirm-ok="{{ __('Delete') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-light-danger" type="submit"><x-icon name="trash" class="me-1" /> {{ __('Delete this person') }}</button></form>
        @endif
    </div>
</div>
@endsection
