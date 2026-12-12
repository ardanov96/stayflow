@component('mail::message')
{{ __('email.reservation_no_show_body', ['code' => $reservationCode, 'property' => $propertyName, 'arrival' => $arrival, 'departure' => $departure]) }}

@if ($feeMinor > 0)
{{ __('email.reservation_no_show_fee', ['fee' => $feeDisplay]) }}
@else
{{ __('email.reservation_no_show_free') }}
@endif

{{ __('email.signature') }}
@endcomponent
