@props(['size' => 32, 'inverse' => false])
@php
    $gradient = 'lg'.\Illuminate\Support\Str::random(6);
@endphp
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
@if ($inverse)
<rect width="40" height="40" rx="11" fill="#fff"/><circle cx="20" cy="12" r="4.2" fill="var(--primary)"/><circle cx="11.5" cy="28" r="4.2" fill="var(--primary)"/><circle cx="28.5" cy="28" r="4.2" fill="var(--primary)"/><path d="M20 16v5M11.5 24v-3h17v3" fill="none" stroke="var(--primary)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
@else
<rect width="40" height="40" rx="11" fill="url(#{{ $gradient }})"/><circle cx="20" cy="12" r="4.2" fill="#fff"/><circle cx="11.5" cy="28" r="4.2" fill="#fff"/><circle cx="28.5" cy="28" r="4.2" fill="#fff"/><path d="M20 16v5M11.5 24v-3h17v3" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
<defs><linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="40" y2="40"><stop style="stop-color:var(--brand-from,#4a8df8)"/><stop offset="1" style="stop-color:var(--brand-to,#5b45e0)"/></linearGradient></defs>
@endif
</svg>
