<x-mail.layout
    :title="'Your '.$site.' password was changed'"
    preheader="If this was you, no action is needed."
    :reason="'This is a security notice about your '.$site.' account.'"
>
    <x-mail.heading>Your password was changed</x-mail.heading>
    <x-mail.p>The password of your {{ $site }} account was just changed, and you were signed out on other devices.</x-mail.p>

    <x-mail.details :rows="[
        'When' => $changedAt,
        'IP address' => $ipAddress,
    ]" />

    <x-mail.notice tone="danger">
        <strong>Was this not you?</strong> Someone else may have access to your account. Reset your password now and contact us.
    </x-mail.notice>

    <x-mail.button :href="$resetUrl">Reset my password</x-mail.button>

    <x-mail.muted>If you changed it yourself, you can safely ignore this email.</x-mail.muted>
</x-mail.layout>
