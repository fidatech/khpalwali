@props(['family' => null, 'level' => null])
@php $level = $family ? $family->needNow() : $level; $tone = \App\Support\Need::tone($level); @endphp
<span class="badge-soft {{ $tone }}">@if ($level === 'urgent')<x-icon name="triangle-exclamation" class="me-1" />@elseif ($level === 'none')<x-icon name="circle-check" class="me-1" />@endif{{ $family ? $family->needLabel() : __(\App\Support\Need::LEVELS[$level] ?? 'Not checked') }}</span>
