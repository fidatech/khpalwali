@extends('layouts.app', ['title' => __('Need check').' '.$check->family->code])
@php $N = \App\Support\Need::class; @endphp

@section('content')
<x-page-header :title="$check->family->label()" icon="clipboard-list" :crumbs="[[__('Need checks'), route('checks.index')], [$check->family->code]]">
    @can('families.view')<a class="btn btn-outline-soft" href="{{ route('families.show', ['id' => $check->family_id]) }}">{{ __('Open the family') }}</a>@endcan
    @if ($check->isRunning() && $user->can('needs.manage'))
        <form method="POST" action="{{ route('checks.cancel', ['id' => $check->id]) }}" data-confirm="{{ __('Cancel this check? The reports are kept, and a new check can be opened.') }}" data-confirm-ok="{{ __('Cancel the check') }}">@csrf<button class="btn btn-light-danger" type="submit">{{ __('Cancel the check') }}</button></form>
    @endif
</x-page-header>
<div class="card"><div class="card-body">
    <dl class="kfacts mb-0"><dt>{{ __('State') }}</dt><dd>{{ __(\App\Models\NeedCheck::STATUSES[$check->status]) }}</dd>
        @if ($check->level)<dt>{{ __('Need') }}</dt><dd><x-need-badge :level="$check->level" /></dd>@endif
        <dt>{{ __('Opened by') }}</dt><dd>{{ $check->opener?->name }} · {{ fmt_date($check->created_at) }}</dd>
        @if ($check->reason)<dt>{{ __('Why now?') }}</dt><dd>{{ $check->reason }}</dd>@endif
        @if ($check->decider)<dt>{{ __('Decided by') }}</dt><dd>{{ $check->decider->name }}: {{ $check->decision_note }}</dd>@endif
        @if ($check->expires_on)<dt>{{ __('Counts until') }}</dt><dd>{{ fmt_date($check->expires_on) }}</dd>@endif</dl>
</div></div>

<div class="row g-3">
    @foreach ($check->visits as $i => $v)
        <div class="col-12 col-lg-6"><div class="card h-100 mb-0">
            <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 card-title mb-0">{{ $v->user->name }}</h2>@if ($open)<x-need-badge :level="$v->level" />@endif</div>
            <div class="card-body">
                @if (! $v->submitted_at)
                    <p class="text-muted mb-0">{{ __('Has not visited yet.') }}</p>
                @elseif (! $open)
                    <p class="text-muted mb-0">{{ __('Has sent the report. It opens when both reports are here.') }}</p>
                @else
                    @php $a = $v->answers; $points = $N::points($a, $perPerson); @endphp
                    <dl class="kfacts"><dt>{{ __('Visited on') }}</dt><dd>{{ fmt_date($v->visited_on) }}</dd><dt>{{ __('People in the house') }}</dt><dd>{{ $a['members'] }}</dd><dt>{{ __('People who earn') }}</dt><dd>{{ $a['earners'] }}</dd><dt>{{ __('Income in a month') }}</dt><dd>{{ number_format($a['income']) }} {{ __('AFN') }}</dd><dt>{{ __('Orphans') }}</dt><dd>{{ $a['orphans'] }}</dd><dt>{{ __('Widow as head') }}</dt><dd>{{ $a['widow'] ? __('Yes') : __('No') }}</dd><dt>{{ __('Ill or disabled') }}</dt><dd>{{ $a['ill'] }}</dd><dt>{{ __('Debt') }}</dt><dd>{{ number_format($a['debt']) }} {{ __('AFN') }}</dd><dt>{{ __('House') }}</dt><dd>{{ __($N::HOUSING[$a['housing']]) }}</dd><dt>{{ __('Food') }}</dt><dd>{{ __($N::FOOD[$a['food']]) }}</dd>@if (! empty($a['note']))<dt>{{ __('Note') }}</dt><dd>{{ $a['note'] }}</dd>@endif</dl>
                    <div class="small text-muted">{{ __('Points') }}: <strong>{{ $v->score }}</strong> = @foreach (array_filter($points) as $label => $n){{ __($label) }} {{ $n }}@if (! $loop->last) + @endif @endforeach</div>
                @endif
            </div>
        </div></div>
    @endforeach
</div>
@if ($mayDecide)
    <form method="POST" action="{{ route('checks.decide', ['id' => $check->id]) }}" class="card mt-3">@csrf
        <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Decision of the shura') }}</h2></div>
        <div class="card-body">@include('partials.problems')<div class="row g-3">
            <div class="col-12 col-md-4"><label class="form-label" for="d-level">{{ __('Need') }}</label><select class="form-select" id="d-level" name="level" required data-plain><option value="">{{ __('Choose…') }}</option>@foreach ($N::LEVELS as $k => $t)<option value="{{ $k }}" @selected(old('level') === $k)>{{ __($t) }}</option>@endforeach</select></div>
            <div class="col-12 col-md-8"><label class="form-label" for="d-note">{{ __('Reason') }}</label><input class="form-control" id="d-note" name="note" value="{{ old('note') }}" required maxlength="1000"></div></div></div>
        <div class="card-footer text-end"><button class="btn btn-primary" type="submit">{{ __('Save the decision') }}</button></div>
    </form>
@endif
@endsection
