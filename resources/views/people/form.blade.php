@php
    $links = ['father' => __('Father of :name', ['name' => $of?->shownName()]), 'mother' => __('Mother of :name', ['name' => $of?->shownName()]), 'child' => __('Child of :name', ['name' => $of?->shownName()]), 'spouse' => __('Husband or wife of :name', ['name' => $of?->shownName()])];
    $title = $person ? __('Edit').': '.$person->shownName() : ($of ? $links[$link] : __('Add a member'));
    $back = $person ? route('people.show', ['id' => $person->id]) : ($of ? route('people.show', ['id' => $of->id]) : route('families.show', ['id' => $family->id]));
    $action = $person ? route('people.update', ['id' => $person->id]) : route('people.store', $of ? ['of' => $of->id, 'link' => $link] : ['family' => $family->id]);
@endphp
@extends('layouts.app', ['title' => $title])

@section('content')
<x-page-header :title="$title" icon="user" :crumbs="[[$family ? $family->label() : __('People'), $back], [$person ? $person->code : __('New')]]" />
<form method="POST" action="{{ $action }}" class="card" data-person-form data-relation-gender="{{ json_encode(\App\Models\Person::RELATION_GENDER) }}">
    @csrf
    @if ($person) @method('PUT') @endif
    <div class="card-body">
        @include('partials.problems')
        <div class="row g-3">
            @foreach ($fields as $field)
                @include('crud.field', ['field' => $field, 'record' => $person])
            @endforeach
        </div>
    </div>
    <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
        <a class="btn btn-light-secondary" href="{{ $back }}">{{ __('Cancel') }}</a>
        @if (! $person && $family)<button type="submit" name="next" value="again" class="btn btn-outline-soft">{{ __('Save and add another') }}</button>@endif
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button>
    </div>
</form>
@endsection
