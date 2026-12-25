@extends('layouts.app', ['title' => __('Visit').' '.$family->code])
@php
    $N = \App\Support\Need::class;
    $boxes = [
        ['members', 'People in the house', $count, null], ['earners', 'People who earn', '', null], ['income', 'Income of the whole family in a month (AFN)', '', 'Write 0 when there is none.'],
        ['orphans', 'Children without a father', '0', null], ['ill', 'People who are seriously ill or disabled', '0', null], ['debt', 'Debt of the family (AFN)', '0', null],
    ];
@endphp

@section('content')
<x-page-header :title="__('Visit').': '.$family->label()" icon="location-dot" :crumbs="[[__('My visits'), route('visits.index')], [$family->code]]" />
<div class="card"><div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
    @if ($contacts)
        <dl class="kfacts mb-0"><dt>{{ __('Phone') }}</dt><dd dir="ltr">{{ $family->phone ?: '—' }}</dd><dt>{{ __('WhatsApp') }}</dt><dd dir="ltr">{{ $family->whatsapp ?: '—' }}</dd><dt>{{ __('Address') }}</dt><dd>{{ $family->address ?: '—' }}</dd></dl>
    @else
        <div>{{ $family->clan->label() }} · {{ $family->place() }}<div class="small text-muted">{{ __('Phone and address open for you until you send your report. Every look is written in the audit log.') }}</div></div>
        <form method="POST" action="{{ route('visits.contacts', ['id' => $visit->id]) }}">@csrf<button class="btn btn-outline-soft" type="submit"><x-icon name="lock" class="me-1" /> {{ __('Show phone and address') }}</button></form>
    @endif
</div></div>
<form method="POST" action="{{ route('visits.store', ['id' => $visit->id]) }}" class="card" data-confirm="{{ __('Send the report? It cannot be changed afterwards.') }}" data-confirm-ok="{{ __('Send') }}" data-confirm-style="primary">@csrf
    <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('What you saw') }}</h2></div>
    <div class="card-body">@include('partials.problems')
        <p class="text-muted">{{ __('Write what you saw yourself. Another person visits the same family; do not talk about your answers with him.') }}</p>
        <div class="row g-3">
            <div class="col-12 col-md-6"><label class="form-label" for="f-visited_on">{{ __('Day of the visit') }}</label><x-date name="visited_on" :value="old('visited_on', today_iso())" required id="f-visited_on" /></div>
            @foreach ($boxes as [$name, $label, $default, $help])
                <div class="col-12 col-md-6"><label class="form-label" for="f-{{ $name }}">{{ __($label) }}</label><input class="form-control @error($name) is-invalid @enderror" id="f-{{ $name }}" name="{{ $name }}" inputmode="numeric" dir="ltr" value="{{ old($name, $default) }}" required autocomplete="off">@if ($help)<div class="form-text">{{ __($help) }}</div>@endif</div>
            @endforeach
            @foreach (['housing' => ['House', $N::HOUSING], 'food' => ['Food', $N::FOOD]] as $name => [$label, $options])
                <div class="col-12 col-md-6"><label class="form-label" for="f-{{ $name }}">{{ __($label) }}</label><select class="form-select" id="f-{{ $name }}" name="{{ $name }}" required data-plain><option value="">{{ __('Choose…') }}</option>@foreach ($options as $k => $t)<option value="{{ $k }}" @selected(old($name) === $k)>{{ __($t) }}</option>@endforeach</select></div>
            @endforeach
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="f-widow" name="widow" value="1" @checked(old('widow'))><label class="form-check-label" for="f-widow">{{ __('A widow is the head of this family') }}</label></div></div>
            <div class="col-12"><label class="form-label" for="f-note">{{ __('Note') }}</label><textarea class="form-control" id="f-note" name="note" rows="3" maxlength="2000">{{ old('note') }}</textarea></div>
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="f-rel" name="not_relative" value="1" required><label class="form-check-label" for="f-rel">{{ __('I visited this family myself, and I am not a near relative of it.') }}</label></div></div>
        </div>
    </div>
    <div class="card-footer text-end"><button class="btn btn-primary" type="submit"><x-icon name="paper-plane" class="me-1" /> {{ __('Send the report') }}</button></div>
</form>
@endsection
