{{-- Finds one person in the register by name or code. The form gets the number of the person. --}}
@props(['name', 'value' => null, 'gender' => null])
@php
    $viewer = auth()->user();
    $chosen = $value ? \App\Models\Person::with(['father', 'marriagesAsWife.husband'])->find($value) : null;
    $text = $chosen ? $chosen->shownName($viewer).($chosen->nameOpenTo($viewer) && $chosen->fatherName() ? ' ('.$chosen->fatherName().')' : '').' · '.$chosen->code : '';
@endphp
<div class="pp" data-person-picker data-url="{{ route('people.search') }}" data-gender="{{ $gender }}" data-none="{{ __('Nobody found') }}">
    <input type="hidden" name="{{ $name }}" value="{{ $chosen?->id }}">
    <input type="text" class="form-control @error($name) is-invalid @enderror" id="f-{{ $name }}" value="{{ $text }}" placeholder="{{ __('Write a name or a code…') }}" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="pp-{{ $name }}">
    <button type="button" class="pp-clear" aria-label="{{ __('Remove') }}" @if (! $chosen) hidden @endif><x-icon name="xmark" /></button>
    <ul class="pp-list" id="pp-{{ $name }}" role="listbox" hidden></ul>
</div>
