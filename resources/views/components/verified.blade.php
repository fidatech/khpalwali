@props(['record', 'small' => false])
@if ($small)
    <span class="{{ $record->isVerified() ? 'text-success' : 'text-muted' }}" title="{{ $record->isVerified() ? __('Verified') : __('Not verified') }}"><x-icon :name="$record->isVerified() ? 'circle-check' : 'hourglass-half'" /><span class="visually-hidden">{{ $record->isVerified() ? __('Verified') : __('Not verified') }}</span></span>
@elseif ($record->isVerified())
    <span class="badge-soft success"><x-icon name="circle-check" class="me-1" />{{ __('Verified') }}</span>
@else
    <span class="badge-soft secondary"><x-icon name="hourglass-half" class="me-1" />{{ __('Not verified') }}</span>
@endif
