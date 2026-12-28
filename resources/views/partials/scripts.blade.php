@php
    $erpText = [
        'cancel' => __('app.actions.cancel'),
        'confirmOk' => __('app.actions.yes'),
        'confirmTitle' => __('app.actions.confirm_title'),
        'noResults' => __('app.nav.no_results'),
        'addNew' => __('New'),
        'failed' => __('Something went wrong. Please try again.'),
    ];
@endphp
<script>window.ERP_TEXT = {{ Illuminate\Support\Js::from($erpText) }};</script>
{{-- every form carries its own key: when it arrives twice, the server saves it once (OncePerForm) --}}
<script>document.addEventListener('submit',function(e){var f=e.target;if(!f.elements._once&&(f.getAttribute('method')||'').toLowerCase()==='post')f.insertAdjacentHTML('beforeend','<input type="hidden" name="_once" value="'+Date.now().toString(36)+Math.random().toString(36).slice(2)+'">')},true)</script>
<script src="{{ asset_v('js/app.js') }}" defer></script>
@stack('scripts')
