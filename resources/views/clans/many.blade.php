@extends('layouts.app', ['title' => __('Add many branches')])

@section('content')
<x-page-header :title="__('Add many branches')" icon="list-check" :crumbs="[[__('Branches'), route('clans.index')], [__('Add many at once')]]" />
<form method="POST" action="{{ route('clans.many.store') }}" class="card">@csrf
    <div class="card-body">@include('partials.problems')
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="m-parent">{{ __('Is a part of') }}</label>
                <select class="form-select mb-3" id="m-parent" name="parent_id" data-search><option value="">{{ __('The tribe itself') }}</option>@foreach ($options as $id => $path)<option value="{{ $id }}" @selected((int) old('parent_id', $parent) === $id)>{{ $path }}</option>@endforeach</select>
                <label class="form-label" for="m-list">{{ __('One branch on each line') }}</label>
                <textarea class="form-control" id="m-list" name="list" rows="14" dir="auto" required>{{ old('list') }}</textarea>
            </div>
            <div class="col-12 col-lg-6">
                <div class="alert alert-info mb-0"><p>{{ __('Put one dash (-) before a branch that is under the line above, two dashes for the next level, and so on. Write the Dari or Pashto name after a line |, or write only the Dari or Pashto name.') }}</p>
<pre class="mb-2" dir="ltr">Babar Khail | ببر خیل
- Akhtar Khail | اختر خیل
- Salih Khail | صالح خیل
-- ...</pre><p class="mb-0">{{ __('A branch that is already there is not added twice.') }}</p></div>
            </div>
        </div>
    </div>
    <div class="card-footer text-end"><button class="btn btn-primary" type="submit"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button></div>
</form>
@endsection
