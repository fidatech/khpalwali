<form method="GET" class="row g-2 mb-3">
    <div class="col-12 col-md">
        <input type="search" class="form-control" name="q" value="{{ $term }}" placeholder="{{ $hint }}" aria-label="{{ __('Search') }}">
    </div>
    @foreach ($filters as $name => [$all, $options])
        <div class="col-6 col-md-auto">
            <select class="form-select" name="{{ $name }}" aria-label="{{ $all }}" onchange="this.form.submit()" {{ $name === 'clan' && count($options) > 8 ? 'data-search' : 'data-plain' }}>
                <option value="">{{ $all }}</option>
                @foreach ($options as $value => $text)
                    <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $text }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    <div class="col-auto"><button class="btn btn-light-secondary" type="submit" title="{{ __('Search') }}" aria-label="{{ __('Search') }}"><x-icon name="magnifying-glass" /></button></div>
</form>
