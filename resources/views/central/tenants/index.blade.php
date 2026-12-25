@extends('layouts.central', ['title' => __('Communities')])

@section('content')
<x-page-header :title="__('Communities')" icon="users" :subtitle="__('This panel does not show what a community has registered.')"><a class="btn btn-primary" href="{{ route('admin.tenants.create') }}"><x-icon name="plus" class="me-1" /> {{ __('New community') }}</a></x-page-header>
<div class="card"><div class="card-body">
    @include('partials.filters', ['filters' => [], 'hint' => __('Search…')])
    @if ($tenants->isEmpty())
        <div class="empty-state"><div class="es-icon"><x-icon name="users" /></div><h2 class="h3">{{ $term !== '' ? __('Nothing found') : __('Nothing here yet') }}</h2></div>
    @else
        <table class="table table-hover w-100"><thead><tr><th>{{ __('Community') }}</th><th>{{ __('Web address') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead><tbody>
            @foreach ($tenants as $t)
                <tr><td><strong>{{ $t->name }}</strong>@if ($t->name_local)<div class="text-muted small" dir="rtl">{{ $t->name_local }}</div>@endif</td>
                    <td><a href="//{{ $t->domain }}" target="_blank" rel="noopener" dir="ltr">{{ $t->domain }}</a></td>
                    <td><span class="badge-soft {{ $t->isActive() ? 'success' : 'warning' }}">{{ __(\App\Models\Central\Tenant::STATUSES[$t->status]) }}</span></td>
                    <td class="text-end text-nowrap"><a class="btn btn-sm btn-light-secondary" href="{{ route('admin.tenants.edit', ['id' => $t->id]) }}">{{ __('Edit') }}</a>
                        <form method="POST" action="{{ route('admin.tenants.status', ['id' => $t->id]) }}" class="d-inline" data-confirm="{{ __('Change the status of this community?') }}" data-confirm-ok="{{ __('app.actions.yes') }}">@csrf<input type="hidden" name="status" value="{{ $t->isActive() ? 'suspended' : 'active' }}"><button type="submit" class="btn btn-sm {{ $t->isActive() ? 'btn-light-danger' : 'btn-light-secondary' }}">{{ $t->isActive() ? __('Suspend') : __('Activate') }}</button></form></td></tr>
            @endforeach
        </tbody></table>{{ $tenants->links('partials.pagination') }}
    @endif
</div></div>
@endsection
