{{-- The place a tree is drawn in, with its buttons. $shape: "side" (grows sideways, good for many branches) or "down". $picture: file name of the picture, or null. --}}
<div class="tree-tools no-print">
    @if ($picture)<div class="tree-find"><input type="search" class="form-control form-control-sm" data-tree-find placeholder="{{ __('Find a branch…') }}" aria-label="{{ __('Find a branch…') }}" autocomplete="off"><span class="small text-muted" data-tree-found role="status"></span></div>@endif
    <div class="btn-group" role="group" aria-label="{{ __('Shape') }}">
        <button type="button" class="btn btn-sm btn-light-secondary" data-tree-shape="side" aria-pressed="{{ $shape === 'side' ? 'true' : 'false' }}">{{ __('Sideways') }}</button>
        <button type="button" class="btn btn-sm btn-light-secondary" data-tree-shape="down" aria-pressed="{{ $shape === 'down' ? 'true' : 'false' }}">{{ __('Downwards') }}</button>
    </div>
    <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="in" aria-label="{{ __('Bigger') }}">+</button>
    <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="out" aria-label="{{ __('Smaller') }}">−</button>
    <button type="button" class="btn btn-sm btn-light-secondary" data-tree-zoom="fit">{{ __('Show all') }}</button>
    <button type="button" class="btn btn-sm btn-light-secondary" data-tree-full>{{ __('Full screen') }}</button>
    @if ($picture)<button type="button" class="btn btn-sm btn-primary" data-tree-picture="{{ $picture }}"><x-icon name="download" class="me-1" /> {{ __('Save as picture') }}</button>@endif
</div>
<div class="tree-view" data-tree data-shape="{{ $shape }}" data-word-married="{{ __('Married to') }}" tabindex="0" role="group" aria-label="{{ $picture ? __('Tree of the tribe') : __('Family tree') }}"></div>
