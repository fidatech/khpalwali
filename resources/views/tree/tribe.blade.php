@extends('layouts.app', ['title' => __('Tree of the tribe')])

@section('content')
<x-page-header :title="__('Tree of the tribe')" icon="folder-tree" :subtitle="$name.' · '.trans_choice(':count branch|:count branches', $count, ['count' => $count]).' · '.trans_choice(':count level|:count levels', $levels, ['count' => $levels])">
    <a class="btn btn-outline-soft" href="{{ route('clans.index') }}"><x-icon name="list-check" class="me-1" /> {{ __('Branches as a list') }}</a>
</x-page-header>

<div class="card tree-card">
    @include('tree.stage', ['shape' => 'side', 'picture' => 'tribe-tree'])
    <script type="application/json" data-tree-json>{!! json_encode($tree, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
    <div class="tree-legend"><span><i class="tl branch"></i>{{ __('Branch') }}</span><span><i class="tl family"></i>{{ __('Family') }}</span><span><i class="tl m"></i>{{ __('Man') }}</span><span><i class="tl f"></i>{{ __('Woman') }}</span><span class="text-muted">{{ __('Press a box to open or close what is under it. Drag to move, two fingers to zoom.') }}</span></div>
</div>
@if (! $count)<div class="alert alert-info">{{ __('Add the main branches first, then the branches under each of them.') }} @can('clans.manage')<a class="alert-link" href="{{ route('clans.many') }}">{{ __('Add many at once') }}</a>@endcan</div>@endif
@endsection
