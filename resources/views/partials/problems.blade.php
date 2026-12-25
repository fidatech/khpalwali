@if ($errors->any())
    <div class="alert alert-danger" role="alert"><strong>{{ __('Please look at this:') }}</strong><ul class="mb-0 mt-1 ps-3">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@error('confirm_double')
    <div class="alert alert-warning"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="confirm_double" name="confirm_double" value="1"><label class="form-check-label" for="confirm_double">{{ __('This is someone else. Save this person as a new one.') }}</label></div></div>
@enderror
