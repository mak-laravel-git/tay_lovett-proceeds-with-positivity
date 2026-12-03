<x-mail.layout
    :title="$purpose->heading()"
    :preheader="'Your code is '.$code.'. It expires in '.$expiresInMinutes.' minutes.'"
    :reason="'You are receiving this email because a code was requested for this address on '.$site.'.'"
>
    <x-mail.heading>{{ $purpose->heading() }}</x-mail.heading>
    <x-mail.p>{{ $purpose->intro($site) }}</x-mail.p>

    <x-mail.code>{{ $code }}</x-mail.code>

    <x-mail.p>The code works once and expires in {{ $expiresInMinutes }} minutes. To {{ $purpose->reason() }}, enter it on the page you came from.</x-mail.p>

    <x-mail.notice tone="warning">Never share this code with anyone. {{ $site }} will never ask you for it by email, chat or phone.</x-mail.notice>

    <x-mail.muted>If you did not ask for this, you can ignore this email. Nobody can use the code without access to your inbox.</x-mail.muted>
</x-mail.layout>
