{{-- Counts as horizontal bars of one colour, each with its number written beside it. --}}
@props(['title', 'rows', 'links' => [], 'icon' => 'chart-column'])
@php $most = max([1, ...array_values($rows)]); $all = max(1, array_sum($rows)); @endphp
<section class="card h-100 mb-0">
    <div class="card-header"><h2 class="h5 card-title mb-0">{{ __($title) }}</h2></div>
    <div class="card-body">
        @if ($rows)
            <ul class="kb">
                @foreach ($rows as $label => $n)
                    <li class="kb-row" title="{{ $label }}: {{ number_format($n) }} ({{ round($n / $all * 100) }}%)">
                        <span class="kb-label">@if (! empty($links[$label]))<a href="{{ $links[$label] }}">{{ $label }}</a>@else{{ $label }}@endif</span>
                        <span class="kb-track"><span class="kb-bar" style="width:{{ max(1, round($n / $most * 100, 1)) }}%"></span></span>
                        <span class="kb-n">{{ number_format($n) }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="text-muted small py-3">{{ __('Nothing yet') }}</div>
        @endif
    </div>
</section>
