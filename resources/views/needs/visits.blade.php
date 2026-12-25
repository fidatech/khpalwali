@extends('layouts.app', ['title' => __('My visits')])

@section('content')
<x-page-header :title="__('My visits')" icon="location-dot" />
<div class="card"><div class="card-body">
    @forelse ($rows as $v)
        @php $waits = ! $v->submitted_at && $v->check->status === \App\Models\NeedCheck::OPEN; @endphp
        @if ($waits)
            <a class="dc-wait-item" href="{{ route('visits.show', ['id' => $v->id]) }}"><span class="dc-wait-dot bg-danger"></span><span class="flex-grow-1"><span dir="ltr">{{ $v->check->family->code }}</span> · {{ $v->check->family->clan->label() }} · {{ $v->check->family->place() }}</span><span class="btn btn-sm btn-primary">{{ __('Visit') }}</span></a>
        @else
            <div class="dc-wait-item"><x-icon name="circle-check" /><span class="flex-grow-1"><span dir="ltr">{{ $v->check->family->code }}</span></span><span class="text-muted small">{{ $v->submitted_at ? __('Sent').' '.fmt_date($v->submitted_at) : __('Cancelled') }}</span></div>
        @endif
    @empty
        <div class="dc-clear"><span class="icon-soft success"><x-icon name="circle-check" /></span><div><strong>{{ __('All clear') }}</strong><span>{{ __('No family waits for your visit.') }}</span></div></div>
    @endforelse
    {{ $rows->links('partials.pagination') }}
</div></div>
@endsection
