@extends('layouts.app', ['title' => $title])

@section('content')
@php
    $filtered = collect($filters ?? [])->contains(fn ($filter) => (string) $filter['value'] !== '');
@endphp
<x-page-header :title="$title" :icon="$icon">
    @isset($headerLinks)
        @foreach ($headerLinks as $link)
            <a class="btn btn-outline-soft" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
        @endforeach
    @endisset
    @if ($canManage && ($softDeletes ?? false))
        @if ($trashed)
            <a class="btn btn-outline-soft" href="{{ route($route.'.index', $routeParams) }}"><x-icon name="arrow-left" class="me-1" /> {{ $title }}</a>
        @else
            <a class="btn btn-outline-soft" href="{{ route($route.'.index', $routeParams + ['deleted' => 1]) }}"><x-icon name="trash" class="me-1" /> {{ __('Deleted') }}</a>
        @endif
    @endif
    @if ($canManage && ! ($trashed ?? false))
        <a class="btn btn-primary" href="{{ route($route.'.create', $routeParams) }}"><x-icon name="plus" class="me-1" /> {{ __('Add :name', ['name' => $singular]) }}</a>
    @endif
</x-page-header>

<div class="card">
    <div class="card-body">
        @if ($trashed ?? false)
            <div class="alert alert-warning">{{ __('Deleted records. They are kept and can be restored.') }}</div>
        @endif
        <form method="GET" class="row g-2 mb-3">
            @if ($trashed ?? false)<input type="hidden" name="deleted" value="1">@endif
            <div class="col-12 col-md">
                <input type="search" class="form-control" name="q" value="{{ $term }}" placeholder="{{ __('Search…') }}" aria-label="{{ __('Search') }}">
            </div>
            @foreach ($filters ?? [] as $filter)
                <div class="col col-md-auto">
                    <select class="form-select" name="{{ $filter['name'] }}" aria-label="{{ $filter['label'] }}" onchange="this.form.submit()">
                        <option value="">{{ $filter['label'] }}</option>
                        @foreach ($filter['options'] as $value => $text)
                            <option value="{{ $value }}" @selected((string) $filter['value'] === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-auto">
                <button class="btn btn-light-secondary" type="submit" title="{{ __('Search') }}" aria-label="{{ __('Search') }}"><x-icon name="magnifying-glass" /></button>
            </div>
        </form>

        @if ($rows->isEmpty())
            <div class="empty-state">
                <div class="es-icon"><x-icon :name="$icon" /></div>
                <h2 class="h3">{{ $term !== '' || $filtered ? __('Nothing found') : __('Nothing here yet') }}</h2>
                @if ($canManage && $term === '' && ! $filtered)
                    <p>{{ __('Press "Add :name" to create the first one.', ['name' => $singular]) }}</p>
                @endif
            </div>
        @else
            <table class="table table-hover w-100">
                <thead>
                    <tr>
                        @foreach (array_keys($columns) as $label)
                            <th>{{ __($label) }}</th>
                        @endforeach
                        <th class="text-end no-print">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $column)
                                <td>{{ $column($row) }}</td>
                            @endforeach
                            <td class="text-end text-nowrap no-print">
                                <div class="act-group">
                                    @foreach ($links($row) as $link)
                                        <a class="btn btn-sm btn-light-secondary" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                                    @endforeach
                                    @if ($trashed ?? false)
                                        <span class="badge bg-secondary-subtle text-secondary">{{ __('Deleted') }} {{ fmt_date($row->deleted_at) }}</span>
                                        <form method="POST" action="{{ route($route.'.restore', $routeParams + ['id' => $row->getKey()]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-soft"><x-icon name="rotate-left" class="me-1" /> {{ __('Restore') }}</button>
                                        </form>
                                    @elseif ($canManage && $editable($row))
                                        <x-act kind="edit" :href="route($route.'.edit', $routeParams + ['id' => $row->getKey()])" />
                                        <form method="POST" action="{{ route($route.'.destroy', $routeParams + ['id' => $row->getKey()]) }}" class="d-inline" data-confirm="{{ __('Delete this? It is kept and can be restored from Deleted.') }}" data-confirm-ok="{{ __('Delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-act kind="delete" />
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $rows->links('partials.pagination') }}
        @endif
    </div>
</div>
@endsection
