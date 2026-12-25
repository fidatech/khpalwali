@extends('layouts.app', ['title' => __('Branches')])

@section('content')
<x-page-header :title="__('Branches')" icon="code-branch" :subtitle="$rows->isNotEmpty() ? trans_choice(':count branch|:count branches', $rows->count(), ['count' => $rows->count()]).' · '.trans_choice(':count level|:count levels', $levels, ['count' => $levels]) : null">
    <a class="btn btn-outline-soft" href="{{ route('tribe.index') }}"><x-icon name="folder-tree" class="me-1" /> {{ __('Tree of the tribe') }}</a>
    @if ($canManage)
        <a class="btn btn-outline-soft" href="{{ route('clans.index', ['deleted' => 1]) }}"><x-icon name="trash" class="me-1" /> {{ __('Deleted') }}</a>
        <a class="btn btn-outline-soft" href="{{ route('clans.many') }}"><x-icon name="list-check" class="me-1" /> {{ __('Add many at once') }}</a>
        <a class="btn btn-primary" href="{{ route('clans.create') }}"><x-icon name="plus" class="me-1" /> {{ __('Add a branch') }}</a>
    @endif
</x-page-header>
<div class="card"><div class="card-body">
    <form method="GET" class="row g-2 mb-3"><div class="col"><input type="search" class="form-control" name="q" placeholder="{{ __('Search…') }}" aria-label="{{ __('Search') }}"></div><div class="col-auto"><button class="btn btn-light-secondary" type="submit" aria-label="{{ __('Search') }}"><x-icon name="magnifying-glass" /></button></div></form>
    @if ($rows->isEmpty())
        <div class="empty-state"><div class="es-icon"><x-icon name="code-branch" /></div><h2 class="h3">{{ __('Nothing here yet') }}</h2><p>{{ __('Add the main branches first, then the branches under each of them.') }}</p></div>
    @else
        <table class="table table-hover w-100 keep-table branch-tree">
            <thead><tr><th>{{ __('Branch') }}</th><th class="text-end">{{ __('Families') }}</th><th class="text-end d-none d-md-table-cell">{{ __('People') }}</th><th class="text-end no-print">{{ __('Actions') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $id => $row)
                    <tr>
                        <td><div class="bt-name" style="--d:{{ min($row['depth'], 8) }}">
                            @if ($row['depth'])<span class="bt-turn" aria-hidden="true"></span>@endif
                            <div class="min-w-0"><span class="visually-hidden">{{ __('Level') }} {{ $row['depth'] + 1 }}:</span>
                                <a class="{{ $row['depth'] ? 'fw-semibold' : 'fw-bold' }}" href="{{ route('families.index', ['clan' => $id]) }}">{{ $row['clan']->label() }}</a>@unless ($row['clan']->is_active) <span class="badge-soft secondary">{{ __('Not active') }}</span>@endunless
                                @if ($row['subs'])<div class="small text-muted">{{ trans_choice(':count branch under it|:count branches under it', $row['subs'], ['count' => $row['subs']]) }}</div>@endif</div>
                        </div></td>
                        <td class="text-end">{{ number_format($row['families']) }}</td>
                        <td class="text-end d-none d-md-table-cell">{{ number_format($row['people']) }}</td>
                        <td class="text-end text-nowrap no-print">@if ($canManage)
                            <a class="btn-act is-teal" href="{{ route('clans.create', ['parent' => $id]) }}" title="{{ __('Add a branch under :name', ['name' => $row['clan']->label()]) }}" aria-label="{{ __('Add a branch under :name', ['name' => $row['clan']->label()]) }}"><x-icon name="plus" /></a>
                            <x-act kind="edit" :href="route('clans.edit', ['id' => $id])" />
                            @if (! $row['subs'] && ! $row['families'])<form method="POST" action="{{ route('clans.destroy', ['id' => $id]) }}" class="d-inline" data-confirm="{{ __('Delete this? It is kept and can be restored from Deleted.') }}" data-confirm-ok="{{ __('Delete') }}">@csrf @method('DELETE')<x-act kind="delete" /></form>@endif
                        @endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="small text-muted mb-0">{{ __('The numbers of a branch include every branch under it.') }}</p>
    @endif
</div></div>
@endsection
