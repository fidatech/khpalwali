@extends('layouts.app', ['title' => __('Family tree')])

@section('content')
<x-page-header :title="$root ? __('Family tree of :name', ['name' => $root->shownName($user)]) : __('Family tree')" icon="sitemap" :crumbs="$root ? [[__('Family tree'), route('tree.index')], [$root->code]] : []">
    @if ($root)<a class="btn btn-outline-soft" href="{{ route('people.show', ['id' => $root->id]) }}"><x-icon name="user" class="me-1" /> {{ __('Open this person') }}</a>@endif
</x-page-header>

@if ($root)
    @if ($above)
        <nav class="tree-above" aria-label="{{ __('Forefathers') }}">
            <span class="text-muted">{{ __('Forefathers') }}:</span>
            @foreach ($above as $a)<a class="btn btn-sm btn-outline-soft" href="{{ route('tree.index', ['root' => $a->id]) }}">{{ $a->shownName($user) }}</a><x-icon name="chevron-right" class="tree-sep" />@endforeach
            <strong>{{ $root->shownName($user) }}</strong>
        </nav>
    @endif
    <div class="card tree-card">
        <div class="tree-tools no-print">
            <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="in" aria-label="{{ __('Bigger') }}">+</button>
            <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="out" aria-label="{{ __('Smaller') }}">−</button>
            <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="fit">{{ __('Show all') }}</button>
        </div>
        <div class="tree-view" data-tree data-more-url="{{ route('tree.data', ['id' => 0]) }}" data-word-more="{{ __('more') }}" data-word-married="{{ __('Married to') }}" tabindex="0" role="group" aria-label="{{ __('Family tree') }}"></div>
        <script type="application/json" data-tree-json>{!! json_encode($tree, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
        <div class="tree-legend"><span><i class="tl m"></i>{{ __('Man') }}</span><span><i class="tl f"></i>{{ __('Woman') }}</span><span><i class="tl late"></i>{{ __('Deceased') }}</span><span class="text-muted">{{ __('Press a name to open or close the children. Drag to move.') }}</span></div>
    </div>
@endif

<div class="card"><div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center"><h2 class="h5 card-title mb-0">{{ __('Start from the oldest known people') }}</h2>
    @if (count($clans) > 1)<form method="GET"><select class="form-select form-select-sm" name="clan" onchange="this.form.submit()" aria-label="{{ __('Branch') }}" data-plain><option value="">{{ __('Every branch') }}</option>@foreach ($clans as $id => $name)<option value="{{ $id }}" @selected($clan === $id)>{{ $name }}</option>@endforeach</select></form>@endif</div>
    <div class="card-body">
        @forelse ($roots as $r)
            <a class="dc-wait-item" href="{{ route('tree.index', ['root' => $r->id]) }}"><x-icon name="sitemap" /><span class="flex-grow-1">{{ $r->name }}@if ($r->father_name) <span class="text-muted">{{ __('son of') }} {{ $r->father_name }}</span>@endif</span><span class="text-muted small">{{ $r->clan?->label() }}</span></a>
        @empty
            <p class="text-muted mb-0">{{ __('The tree grows by itself when families and their members are registered. To add an ancestor, open a person and press "Add" beside Father.') }}</p>
        @endforelse
        {{ $roots->links('partials.pagination') }}
    </div>
</div>
@endsection
