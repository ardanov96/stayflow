@component('mail::message')
{{ __('email.reservation_cancelled_body', ['code' => $reservationCode, 'property' => $propertyName, 'arrival' => $arrival, 'departure' => $departure]) }}

@if ($feeMinor > 0)
{{ __('email.reservation_cancelled_fee', ['fee' => $feeDisplay]) }}
@else
{{ __('email.reservation_cancelled_free') }}
@endif

@if ($reason !== null && $reason !== '')
{{ __('email.reservation_cancelled_reason', ['reason' => $reason]) }}
@endif

{{ __('email.signature') }}
@endcomponent
