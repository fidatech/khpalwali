@extends('layouts.app', ['title' => __('Need checks')])

@section('content')
<x-page-header :title="__('Need checks')" icon="clipboard-list" :subtitle="__('Two people visit a family separately. When they disagree, the shura decides.')" />
@if ($due)<div class="alert alert-warning"><a class="alert-link" href="{{ route('families.index', ['need' => 'unknown']) }}">{{ trans_choice(':count family has to be checked again.|:count families have to be checked again.', $due, ['count' => $due]) }}</a></div>@endif
<div class="card"><div class="card-body">
    <form method="GET" class="mb-3"><select class="form-select w-auto" name="status" onchange="this.form.submit()" aria-label="{{ __('State') }}" data-plain><option value="">{{ __('Every state') }}</option>@foreach (\App\Models\NeedCheck::STATUSES as $k => $t)<option value="{{ $k }}" @selected($status === $k)>{{ __($t) }}</option>@endforeach</select></form>
    @if ($rows->isEmpty())
        <div class="empty-state"><div class="es-icon"><x-icon name="clipboard-list" /></div><h2 class="h3">{{ __('No checks here') }}</h2><p>{{ __('A check is opened from the page of a family.') }}</p></div>
    @else
        <table class="table table-hover w-100"><thead><tr><th>{{ __('Family') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Opened') }}</th><th>{{ __('Visits') }}</th><th>{{ __('State') }}</th><th>{{ __('Need') }}</th></tr></thead><tbody>
            @foreach ($rows as $c)
                <tr><td><a class="fw-semibold" href="{{ route('checks.show', ['id' => $c->id]) }}">{{ $c->family->label() }}</a> <span class="small text-muted" dir="ltr">{{ $c->family->code }}</span>@if (in_array($c->id, $mine, true)) <span class="badge bg-danger">{{ __('Waits for you') }}</span>@endif</td><td>{{ $c->family->clan->label() }}</td><td>{{ fmt_date($c->created_at) }}</td><td>{{ __(':a of :b', ['a' => $c->visits->whereNotNull('submitted_at')->count(), 'b' => 2]) }}</td><td>{{ __(\App\Models\NeedCheck::STATUSES[$c->status]) }}</td><td>@if ($c->level)<x-need-badge :level="$c->level" />@endif</td></tr>
            @endforeach
        </tbody></table>{{ $rows->links('partials.pagination') }}
    @endif
</div></div>
@endsection
