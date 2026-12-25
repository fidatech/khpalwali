@extends('layouts.app', ['title' => __('Families')])

@section('content')
<x-page-header :title="__('Families')" icon="house" :subtitle="trans_choice(':count family|:count families', $rows->total(), ['count' => number_format($rows->total())])">
    @can('families.manage')
        <a class="btn btn-primary" href="{{ route('families.create') }}"><x-icon name="plus" class="me-1" /> {{ __('Register a family') }}</a>
    @endcan
</x-page-header>
<div class="card"><div class="card-body">
    @include('partials.filters', ['hint' => __('Name of the head or code of the family…')])
    @if ($rows->isEmpty())
        <div class="empty-state"><div class="es-icon"><x-icon name="house" /></div><h2 class="h3">{{ __('No families here') }}</h2></div>
    @else
        <table class="table table-hover w-100">
            <thead><tr><th>{{ __('Family') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Place') }}</th><th class="text-end">{{ __('Members') }}</th>@if ($seeNeed)<th>{{ __('Need') }}</th>@endif<th>{{ __('State') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $family)
                    <tr>
                        <td><a class="fw-semibold" href="{{ route('families.show', ['id' => $family->id]) }}">{{ $family->label() }}</a><div class="small text-muted" dir="ltr">{{ $family->code }}</div></td>
                        <td>{{ $family->clan->label() }}</td>
                        <td>{{ $family->place() }}</td>
                        <td class="text-end">{{ $family->members_count }}</td>
                        @if ($seeNeed)<td><x-need-badge :family="$family" /></td>@endif
                        <td><x-verified :record="$family" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $rows->links('partials.pagination') }}
    @endif
</div></div>
@endsection
