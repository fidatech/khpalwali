@extends('layouts.app', ['title' => __('app.dashboard.title')])

@php
    $go = fn (string $route, array $q = []) => route($route, array_filter($q + ['clan' => $clan ?? null]));
@endphp

@section('content')
<x-page-header :title="__('app.dashboard.title')" icon="gauge-high" :subtitle="$figures ? ($user->clan?->label() ?? null) : null">
    @if ($figures && count($clans) > 1)
        @if ($clan)<a class="btn btn-outline-soft" href="{{ route('dashboard', array_filter(['clan' => $above])) }}"><x-icon name="arrow-up" class="me-1" /> {{ __('One level up') }}</a>@endif
        <form method="GET" class="no-print"><select class="form-select" name="clan" onchange="this.form.submit()" aria-label="{{ __('Branch') }}" data-search><option value="">{{ __('Every branch') }}</option>@foreach ($clans as $id => $name)<option value="{{ $id }}" @selected($clan === $id)>{{ $name }}</option>@endforeach</select></form>
    @endif
    @can('families.manage')<a class="btn btn-primary" href="{{ route('families.create') }}"><x-icon name="plus" class="me-1" /> {{ __('Register a family') }}</a>@endcan
</x-page-header>

@if ($waiting || ! $figures)
    <div class="card dc-wait"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Waiting for you') }}</h2></div><div class="card-body">
        @forelse ($waiting as [$label, $n, $url, $tone])
            <a class="dc-wait-item" href="{{ $url }}"><span class="dc-wait-dot bg-{{ $tone }}"></span><span class="flex-grow-1">{{ __($label) }}</span><span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}">{{ $n }}</span><x-icon name="chevron-right" /></a>
        @empty
            <div class="dc-clear"><span class="icon-soft success"><x-icon name="circle-check" /></span><div><strong>{{ __('All clear') }}</strong><span>{{ __('Nothing is waiting.') }}</span></div></div>
        @endforelse
    </div></div>
@endif

@if ($figures)
    <div class="dc-stats mb-3">
        @foreach ([
            ['Families', $figures['families'], 'house', 'primary', $go('families.index')],
            ['People', $figures['people'], 'users', 'primary', $go('people.index')],
            ['Men', $figures['men'], 'user', 'info', $go('people.index', ['gender' => 'm'])],
            ['Women', $figures['women'], 'user', 'purple', $go('people.index', ['gender' => 'f'])],
            ['Children under 18', $figures['children'], 'user-group', 'teal', null],
            ['Children without a father', $figures['orphans'], 'heart-pulse', 'warning', null],
            ['Live abroad', $figures['abroad'], 'globe', 'info', null],
            ['Offer their skill', $figures['helpers'], 'handshake', 'success', $go('people.index', ['show' => 'helpers'])],
        ] as [$label, $n, $icon, $tone, $url])
            <{{ $url ? 'a' : 'div' }} class="dc-stat {{ $url ? 'is-link' : '' }}" @if ($url) href="{{ $url }}" @endif>
                <span class="icon-soft {{ $tone }}"><x-icon :name="$icon" /></span>
                <div class="min-w-0"><div class="dc-stat-value">{{ number_format($n) }}</div><div class="dc-stat-label">{{ __($label) }}</div></div>
            </{{ $url ? 'a' : 'div' }}>
        @endforeach
    </div>
    <p class="small text-muted">{{ __(':p% of the people are verified by a second person.', ['p' => $figures['people'] ? round($figures['verified'] / $figures['people'] * 100) : 0]) }}@if ($figures['ageless']) {{ trans_choice(':count person has no year of birth, so is not counted as a child or an adult.|:count people have no year of birth, so are not counted as children or adults.', $figures['ageless'], ['count' => number_format($figures['ageless'])]) }}@endif</p>

    @if ($needs && array_sum($needs))
        <section class="card">
            <div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Need of families') }}</h2></div>
            <div class="card-body">
                <div class="needbar" role="img" aria-label="@foreach ($needs as $level => $n){{ __(\App\Support\Need::LEVELS[$level] ?? 'Not checked') }} {{ $n }}. @endforeach">@foreach ($needs as $level => $n)@if ($n)<span class="nb-{{ $level }}" style="flex-grow:{{ $n }}" title="{{ __(\App\Support\Need::LEVELS[$level] ?? 'Not checked') }}: {{ number_format($n) }}"></span>@endif @endforeach</div>
                <div class="needkey">@foreach ($needs as $level => $n)<a href="{{ $go('families.index', ['need' => $level]) }}"><i class="nb-{{ $level }}"></i><span>{{ __(\App\Support\Need::LEVELS[$level] ?? 'Not checked') }}</span><strong>{{ number_format($n) }}</strong></a>@endforeach</div>
            </div>
        </section>
    @endif

    <div class="row g-3 mt-0">@foreach ($charts as $chart)<div class="col-12 col-lg-6"><x-bars :title="$chart[0]" :rows="$chart[2]" :links="$chart[3] ?? []" /></div>@endforeach</div>
@endif
@endsection
