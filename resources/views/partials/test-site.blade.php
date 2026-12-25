@if (config('app.test_site'))
    <div class="test-site no-print" role="note"><x-icon name="flask" /> {{ __('Test site. Every family here is invented. Do not enter real people.') }}</div>
@endif
