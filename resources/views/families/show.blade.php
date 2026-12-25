@extends('layouts.app', ['title' => $family->label()])

@php
    $running = $checks?->first(fn ($c) => $c->isRunning());
    $canEdit = $user->can('families.manage');
@endphp

@section('content')
<x-page-header :title="$family->label()" icon="house" :crumbs="[[__('Families'), route('families.index')], [$family->code]]">
    @if ($family->head?->gender === 'm')<a class="btn btn-outline-soft" href="{{ route('tree.index', ['root' => $family->head_id]) }}"><x-icon name="sitemap" class="me-1" /> {{ __('Family tree') }}</a>@endif
    @if ($family->mayBeVerifiedBy($user))
        <form method="POST" action="{{ route('families.verify', ['id' => $family->id]) }}">@csrf<button class="btn btn-success" type="submit"><x-icon name="check" class="me-1" /> {{ __('Verify') }}</button></form>
    @endif
    @if ($canEdit)<a class="btn btn-primary" href="{{ route('families.edit', ['id' => $family->id]) }}"><x-icon name="pen" class="me-1" /> {{ __('Edit') }}</a>@endif
</x-page-header>

<div class="row g-3">
    <div class="col-12 col-xl-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h5 card-title mb-0">{{ __('Members') }} <span class="text-muted">({{ $members->count() }})</span></h2>
                @if ($canEdit)<a class="btn btn-sm btn-primary" href="{{ route('people.create', ['family' => $family->id]) }}"><x-icon name="user-plus" class="me-1" /> {{ __('Add a member') }}</a>@endif
            </div>
            <div class="card-body">
                <table class="table table-hover w-100">
                    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Relation') }}</th><th>{{ __('Born') }}</th><th>{{ __('Education') }}</th><th>{{ __('Work') }}</th><th>{{ __('State') }}</th></tr></thead>
                    <tbody>
                        @foreach ($members as $m)
                            <tr>
                                <td><a class="fw-semibold" href="{{ route('people.show', ['id' => $m->id]) }}">{{ $m->shownName($user) }}</a>@unless ($m->is_living)<span class="badge-soft secondary ms-1">{{ __('Deceased') }}</span>@endunless</td>
                                <td>{{ __(\App\Models\Person::RELATIONS[$m->relation] ?? $m->relation) }}</td>
                                <td class="text-nowrap">{{ $m->years() }}@if ($m->age() !== null) <span class="text-muted small">({{ __(':n years', ['n' => $m->age()]) }})</span>@endif</td>
                                <td>{{ $m->education ? __(\App\Models\Person::EDUCATION[$m->education]) : '' }}</td>
                                <td>{{ $m->profession ?: ($m->work_status ? __(\App\Models\Person::WORK[$m->work_status]) : '') }}</td>
                                <td><x-verified :record="$m" small /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($checks !== null)
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 card-title mb-0">{{ __('Need of the family') }}</h2><x-need-badge :family="$family" /></div>
                <div class="card-body">
                    @if ($family->needNow())<p class="small text-muted">{{ __('Counts until :date, then it is checked again.', ['date' => fmt_date($family->need_expires_on)]) }}</p>@endif
                    @foreach ($checks as $check)
                        <a class="dc-wait-item" href="{{ route('checks.show', ['id' => $check->id]) }}"><x-icon name="clipboard-list" /><span class="flex-grow-1">{{ fmt_date($check->created_at) }} · {{ __(\App\Models\NeedCheck::STATUSES[$check->status]) }}</span>@if ($check->level)<x-need-badge :level="$check->level" />@endif</a>
                    @endforeach
                    @can('needs.manage')
                        @if (! $running)
                            @if ($visitors->count() >= 2)
                                <form method="POST" action="{{ route('checks.store', ['id' => $family->id]) }}" class="row g-2 mt-2">
                                    @csrf
                                    <div class="col-12"><strong>{{ __('Open a new check') }}</strong><div class="form-text mt-0">{{ __('Two people visit the family separately. Neither sees the report of the other. Near relatives are refused.') }}</div></div>
                                    @foreach (['First visitor', 'Second visitor'] as $i => $label)
                                        <div class="col-12 col-md-6"><label class="form-label" for="v{{ $i }}">{{ __($label) }}</label>
                                            <select class="form-select" id="v{{ $i }}" name="visitors[]" required data-plain><option value="">{{ __('Choose…') }}</option>@foreach ($visitors as $v)<option value="{{ $v->id }}" @selected((string) old("visitors.$i") === (string) $v->id)>{{ $v->name }}</option>@endforeach</select></div>
                                    @endforeach
                                    <div class="col-12"><label class="form-label" for="v-reason">{{ __('Why now? (not needed)') }}</label><input class="form-control" id="v-reason" name="reason" maxlength="500" value="{{ old('reason') }}"></div>
                                    <div class="col-12"><button class="btn btn-primary" type="submit">{{ __('Open the check') }}</button></div>
                                </form>
                            @else
                                <p class="text-muted small mb-0">{{ __('To open a check, first add two users who may visit families.') }}</p>
                            @endif
                        @endif
                    @endcan
                </div>
            </div>
        @endif
    </div>

    <div class="col-12 col-xl-4">
        <div class="card">
            <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('The family') }}</h2></div>
            <div class="card-body">
                <dl class="kfacts">
                    <dt>{{ __('Code') }}</dt><dd dir="ltr">{{ $family->code }}</dd>
                    <dt>{{ __('Branch') }}</dt><dd>{{ $family->clan->label() }}</dd>
                    <dt>{{ __('Country') }}</dt><dd>{{ __($family->country) }}</dd>
                    <dt>{{ __('Province') }}</dt><dd>{{ $family->province ? __($family->province) : '—' }}</dd>
                    <dt>{{ __('District or city') }}</dt><dd>{{ $family->district ?: '—' }}</dd>
                    <dt>{{ __('Agreed to be registered') }}</dt><dd>{{ $family->consent_on ? fmt_date($family->consent_on) : '—' }}</dd>
                    <dt>{{ __('State') }}</dt><dd><x-verified :record="$family" /></dd>
                    <dt>{{ __('Written by') }}</dt><dd>{{ $family->creator?->name ?? '—' }}</dd>
                    @if ($family->isVerified())<dt>{{ __('Verified by') }}</dt><dd>{{ $family->verifier?->name }} · {{ fmt_date($family->verified_at) }}</dd>@endif
                </dl>
            </div>
        </div>
        @can('contacts.view')
            <div class="card">
                <div class="card-header"><h2 class="h5 card-title mb-0"><x-icon name="lock" class="me-1" /> {{ __('Phone and address') }}</h2></div>
                <div class="card-body">
                    @if ($contacts)
                        <dl class="kfacts">
                            <dt>{{ __('Phone') }}</dt><dd dir="ltr">{{ $family->phone ?: '—' }}</dd>
                            <dt>{{ __('WhatsApp') }}</dt><dd dir="ltr">{{ $family->whatsapp ?: '—' }}</dd>
                            <dt>{{ __('Address') }}</dt><dd>{{ $family->address ?: '—' }}</dd>
                            @if ($family->notes)<dt>{{ __('Private note') }}</dt><dd>{{ $family->notes }}</dd>@endif
                        </dl>
                    @else
                        <p class="small text-muted">{{ __('Hidden. When you open it, your name and the time are written in the audit log.') }}</p>
                        <form method="POST" action="{{ route('families.contacts', ['id' => $family->id]) }}">@csrf<button class="btn btn-outline-soft" type="submit"><x-icon name="eye" class="me-1" /> {{ __('Show') }}</button></form>
                    @endif
                </div>
            </div>
        @endcan
        @if ($canEdit && $members->count() <= 1)
            <form method="POST" action="{{ route('families.destroy', ['id' => $family->id]) }}" data-confirm="{{ __('Delete this family? Its head stays in the family tree.') }}" data-confirm-ok="{{ __('Delete') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-light-danger" type="submit"><x-icon name="trash" class="me-1" /> {{ __('Delete this family') }}</button></form>
        @endif
    </div>
</div>
@endsection
