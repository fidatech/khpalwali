@extends('layouts.app', ['title' => __('Settings')])
@php
    $canManage = auth()->user()->can('settings.manage');
    $text = fn (string $key, ?string $default = null) => old($key, setting($key, $default));
@endphp

@section('content')
<x-page-header :title="__('Settings')" icon="gear" />
<form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
    @csrf @method('PUT')
    <fieldset @disabled(! $canManage)>
    @include('partials.problems')
    <div class="card"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('The community') }}</h2></div><div class="card-body"><div class="row g-3">
        <div class="col-12 col-md-6"><label class="form-label" for="s1">{{ __('Name') }}</label><input class="form-control" id="s1" name="company_name" value="{{ $text('company_name') }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="s2">{{ __('Name in Dari or Pashto') }}</label><input class="form-control" id="s2" name="company_name_local" value="{{ $text('company_name_local') }}" dir="rtl"></div>
        <div class="col-12 col-md-4"><label class="form-label" for="s3">{{ __('Phone') }}</label><input class="form-control" id="s3" name="company_phone" value="{{ $text('company_phone') }}" dir="ltr"></div>
        <div class="col-12 col-md-4"><label class="form-label" for="s4">{{ __('Email address') }}</label><input type="email" class="form-control" id="s4" name="company_email" value="{{ $text('company_email') }}" dir="ltr"></div>
        <div class="col-12 col-md-4"><label class="form-label" for="s5">{{ __('Address') }}</label><input class="form-control" id="s5" name="company_address" value="{{ $text('company_address') }}"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="s6">{{ __('Logo') }}</label><input type="file" class="form-control" id="s6" name="logo" accept=".png,.jpg,.jpeg,.webp">@if (setting('company_logo'))<div class="d-flex align-items-center gap-3 mt-2"><img class="erp-logo-preview" src="{{ route('settings.logo') }}?v={{ md5(setting('company_logo')) }}" alt=""><label class="form-check-label"><input class="form-check-input" type="checkbox" name="remove_logo" value="1"> {{ __('Remove') }}</label></div>@endif</div>
    </div></div></div>
    <div class="card"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Language and dates') }}</h2></div><div class="card-body"><div class="row g-3">
        <div class="col-12 col-md-4"><label class="form-label" for="s7">{{ __('Calendar') }}</label><select class="form-select" id="s7" name="calendar" data-plain>@foreach (['shamsi' => __('Solar Hijri (1405/08/05)'), 'gregorian' => __('Gregorian (27/10/2026)')] as $k => $t)<option value="{{ $k }}" @selected($text('calendar', 'shamsi') === $k)>{{ $t }}</option>@endforeach</select></div>
        @foreach (['font_fa' => 'Font of Dari text', 'font_ps' => 'Font of Pashto text'] as $key => $label)
            <div class="col-12 col-md-4"><label class="form-label" for="{{ $key }}">{{ __($label) }}</label><select class="form-select" id="{{ $key }}" name="{{ $key }}" data-plain><option value="">{{ __('Usual') }}</option>@foreach ($fonts as $k => $t)<option value="{{ $k }}" @selected($text($key) === $k)>{{ $t }}</option>@endforeach</select></div>
        @endforeach
    </div></div></div>
    <div class="card"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Need of families') }}</h2></div><div class="card-body"><div class="row g-3">
        <div class="col-12 col-md-6"><label class="form-label" for="s8">{{ __('What one person needs in a month (AFN)') }}</label><input class="form-control" id="s8" name="need_per_person" inputmode="decimal" dir="ltr" value="{{ $text('need_per_person', '3000') }}" required><div class="form-text">{{ __('The shura sets this figure. The starting figure is only an example, not an official poverty line.') }}</div></div>
        <div class="col-12 col-md-6"><label class="form-label" for="s9">{{ __('Check a family again after (months)') }}</label><input class="form-control" id="s9" name="recheck_months" inputmode="numeric" dir="ltr" value="{{ $text('recheck_months', '6') }}" required></div>
        <div class="col-12 small text-muted">{{ __('Levels by points') }}: @foreach (array_reverse($levels) as $level => $from){{ __(\App\Support\Need::LEVELS[$level]) }} {{ $from }}+@if (! $loop->last) · @endif @endforeach</div>
    </div></div></div>
    @if ($canManage)<div class="text-end"><button class="btn btn-primary" type="submit"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button></div>@endif
    </fieldset>
</form>
@endsection
