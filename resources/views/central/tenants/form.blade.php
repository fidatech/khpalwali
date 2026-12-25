@extends('layouts.central', ['title' => $tenant ? __('Edit') : __('New community')])
@php
    $fields = [
        ['name' => 'name', 'label' => 'Name', 'rules' => ['required']], ['name' => 'name_local', 'label' => 'Name in Dari or Pashto'],
        ['name' => 'domain', 'label' => 'Web address', 'help' => 'Leave empty: the short name is put before the domain of the system.'],
    ];
    if (! $tenant) {
        $fields[] = ['name' => 'slug', 'label' => 'Short name', 'rules' => ['required'], 'help' => 'Small English letters, for example shaikhmohammadi. It is used in the address and the database.'];
        $fields[] = ['name' => 'h', 'type' => 'heading', 'label' => 'First administrator', 'icon' => 'user-shield'];
        $fields[] = ['name' => 'owner_name', 'label' => 'Full name', 'rules' => ['required']];
        $fields[] = ['name' => 'owner_email', 'label' => 'Email address', 'type' => 'email', 'rules' => ['required']];
        $fields[] = ['name' => 'owner_password', 'label' => 'Password', 'type' => 'password', 'rules' => ['required'], 'help' => 'At least 8 characters'];
    }
    $fields[] = ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'col' => 12];
@endphp

@section('content')
<x-page-header :title="$tenant ? $tenant->name : __('New community')" icon="users" :crumbs="[[__('Communities'), route('admin.tenants.index')], [$tenant ? __('Edit') : __('New')]]" />
<form method="POST" action="{{ $tenant ? route('admin.tenants.update', ['id' => $tenant->id]) : route('admin.tenants.store') }}" class="card">@csrf @if ($tenant) @method('PUT') @endif
    <div class="card-body">@include('partials.problems')<div class="row g-3">@foreach ($fields as $field)@include('crud.field', ['record' => $tenant])@endforeach</div></div>
    <div class="card-footer text-end"><button class="btn btn-primary" type="submit"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button></div>
</form>
@endsection
