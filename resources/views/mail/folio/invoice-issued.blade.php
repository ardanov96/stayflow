@component('mail::message')
{{ __('email.invoice_issued_body', ['number' => $invoiceNumber, 'property' => $propertyName]) }}

{{ __('email.invoice_issued_total', ['total' => $grandTotalDisplay, 'balance' => $balanceDueDisplay]) }}

{{ __('email.invoice_issued_attachment_note') }}

{{ __('email.signature') }}
@endcomponent
