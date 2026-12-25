@extends('layouts.app', ['title' => __('To verify')])

@section('content')
<x-page-header :title="__('To verify')" icon="user-check" :subtitle="__('What others have written. You cannot verify what you wrote or changed yourself.')" />
@if ($families->isEmpty() && $people->isEmpty())
    <div class="card"><div class="card-body"><div class="dc-clear"><span class="icon-soft success"><x-icon name="circle-check" /></span><div><strong>{{ __('All clear') }}</strong><span>{{ __('Nothing is waiting.') }}</span></div></div></div></div>
@endif
@if ($families->isNotEmpty())
    <div class="card"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('Families') }} ({{ $families->total() }})</h2></div><div class="card-body">
        <table class="table table-hover w-100"><thead><tr><th>{{ __('Family') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Place') }}</th><th class="text-end">{{ __('Members') }}</th><th>{{ __('Written by') }}</th><th class="no-print"></th></tr></thead><tbody>
            @foreach ($families as $f)
                <tr><td><a class="fw-semibold" href="{{ route('families.show', ['id' => $f->id]) }}">{{ $f->label() }}</a> <span class="small text-muted" dir="ltr">{{ $f->code }}</span></td><td>{{ $f->clan->label() }}</td><td>{{ $f->place() }}</td><td class="text-end">{{ $f->members_count }}</td><td>{{ $f->creator?->name }}</td>
                    <td class="text-end no-print"><form method="POST" action="{{ route('families.verify', ['id' => $f->id]) }}">@csrf<button class="btn btn-sm btn-success" type="submit">{{ __('Verify') }}</button></form></td></tr>
            @endforeach
        </tbody></table>{{ $families->links('partials.pagination') }}
    </div></div>
@endif
@if ($people->isNotEmpty())
    <div class="card"><div class="card-header"><h2 class="h5 card-title mb-0">{{ __('People') }} ({{ $people->total() }})</h2></div><div class="card-body">
        <table class="table table-hover w-100"><thead><tr><th>{{ __('Name') }}</th><th>{{ __("Father's name") }}</th><th>{{ __('Born') }}</th><th>{{ __('Family') }}</th><th>{{ __('Who told us this') }}</th><th>{{ __('Written by') }}</th><th class="no-print"></th></tr></thead><tbody>
            @foreach ($people as $p)
                <tr><td><a class="fw-semibold" href="{{ route('people.show', ['id' => $p->id]) }}">{{ $p->shownName($user) }}</a></td><td>{{ $p->fatherName() }}</td><td>{{ $p->years() }}</td><td dir="ltr">{{ $p->family?->code }}</td><td>{{ $p->told_by }}</td><td>{{ $p->creator?->name }}</td>
                    <td class="text-end no-print"><form method="POST" action="{{ route('people.verify', ['id' => $p->id]) }}">@csrf<button class="btn btn-sm btn-success" type="submit">{{ __('Verify') }}</button></form></td></tr>
            @endforeach
        </tbody></table>{{ $people->links('partials.pagination') }}
    </div></div>
@endif
@endsection
