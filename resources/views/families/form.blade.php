@extends('layouts.app', ['title' => $family ? __('Edit family') : __('Register a family')])

@section('content')
<x-page-header :title="$family ? __('Edit family').' '.$family->code : __('Register a family')" icon="house" :crumbs="[[__('Families'), route('families.index')], [$family ? $family->code : __('New')]]" />
<form method="POST" action="{{ $family ? route('families.update', ['id' => $family->id]) : route('families.store') }}" class="card">
    @csrf
    @if ($family) @method('PUT') @endif
    <div class="card-body">
        @include('partials.problems')
        <div class="row g-3">
            @foreach ($fields as $field)
                @include('crud.field', ['field' => $field, 'record' => $family])
            @endforeach
        </div>
    </div>
    <div class="card-footer d-flex gap-2 justify-content-end">
        <a class="btn btn-light-secondary" href="{{ $family ? route('families.show', ['id' => $family->id]) : route('families.index') }}">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button>
    </div>
</form>
@endsection
