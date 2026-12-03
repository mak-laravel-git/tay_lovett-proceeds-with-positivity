<x-mail.layout
    :title="'The email of your '.$site.' account was changed'"
    preheader="Your account now uses a different email address."
    :reason="'This is a security notice about your '.$site.' account. It was sent to the address the account used before.'"
>
    <x-mail.heading>Your account email was changed</x-mail.heading>
    <x-mail.p>The email address of your {{ $site }} account was changed. From now on we will write to the new address, so you will not get account emails here any more.</x-mail.p>

    <x-mail.details :rows="[
        'New address' => $newEmail,
        'When' => $changedAt,
        'IP address' => $ipAddress,
    ]" />

    <x-mail.notice tone="danger">
        <strong>Was this not you?</strong> Contact us right away so we can secure your account.
    </x-mail.notice>

    <x-mail.muted>If you made this change yourself, you do not need to do anything.</x-mail.muted>
</x-mail.layout>
