@extends('layouts.app', ['title' => __('People')])

@section('content')
<x-page-header :title="__('People')" icon="users" :subtitle="trans_choice(':count person|:count people', $rows->total(), ['count' => number_format($rows->total())])" />
<div class="card"><div class="card-body">
    @include('partials.filters', ['hint' => __('Name, profession, skill or code…')])
    @if ($rows->isEmpty())
        <div class="empty-state"><div class="es-icon"><x-icon name="users" /></div><h2 class="h3">{{ __('Nobody found') }}</h2><p>{{ __('People are added from the page of their family.') }}</p></div>
    @else
        <table class="table table-hover w-100">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __("Father's name") }}</th><th>{{ __('Born') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Family') }}</th><th>{{ __('Work') }}</th><th>{{ __('State') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $p)
                    <tr>
                        <td><a class="fw-semibold" href="{{ route('people.show', ['id' => $p->id]) }}">{{ $p->shownName($user) }}</a><div class="small text-muted" dir="ltr">{{ $p->code }}</div></td>
                        <td>{{ $p->fatherName() }}</td>
                        <td class="text-nowrap">{{ $p->years() }}</td>
                        <td>{{ $p->clan?->label() }}</td>
                        <td dir="ltr">@if ($p->family)<a href="{{ route('families.show', ['id' => $p->family_id]) }}">{{ $p->family->code }}</a>@endif</td>
                        <td>{{ $p->profession ?: ($p->work_status ? __(\App\Models\Person::WORK[$p->work_status]) : '') }}</td>
                        <td>@if ($p->is_living)<x-verified :record="$p" />@else<span class="badge-soft secondary">{{ __('Deceased') }}</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $rows->links('partials.pagination') }}
    @endif
</div></div>
@endsection
