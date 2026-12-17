<x-mail::message>
# {{ __('email.staff_invitation_subject', ['organization' => $organizationName]) }}

{{ __('email.staff_invitation_body', ['organization' => $organizationName, 'role' => $roleLabel]) }}

<x-mail::button :url="$acceptUrl">
{{ __('email.staff_invitation_cta') }}
</x-mail::button>

{{ __('email.staff_invitation_expiry', ['expires_at' => $expiresAtDisplay]) }}
</x-mail::message>
