@php
    $heading = match ($kind) {
        'banned' => 'Your account was banned',
        'suspended' => 'Your account was suspended',
        default => 'Your account access was restored',
    };
@endphp
<x-mail.layout
    :title="$heading"
    :preheader="$heading.'.'"
    :reason="'This is an account notice from '.$site.'.'"
>
    <x-mail.heading>{{ $heading }}</x-mail.heading>

    @if ($kind === 'banned')
        <x-mail.p>Your {{ $site }} account has been banned for breaking our rules, and you can no longer sign in or use it.</x-mail.p>
        @if (filled($reason))
            <x-mail.notice tone="danger"><strong>Reason:</strong> {{ $reason }}</x-mail.notice>
        @endif
        <x-mail.p>If you think this is a mistake, contact us and include the email address of your account.</x-mail.p>
    @elseif ($kind === 'suspended')
        <x-mail.p>Your {{ $site }} account is suspended for now. You cannot use it until the suspension ends.</x-mail.p>
        <x-mail.details :rows="['Suspended until' => $until]" />
        @if (filled($reason))
            <x-mail.notice tone="warning"><strong>Reason:</strong> {{ $reason }}</x-mail.notice>
        @endif
        <x-mail.p>After that date you can sign in again as usual. If you think this is a mistake, contact us.</x-mail.p>
    @else
        <x-mail.p>Good news: the restriction on your {{ $site }} account has been lifted and you can sign in again.</x-mail.p>
        <x-mail.button :href="$loginUrl">Sign in</x-mail.button>
    @endif
</x-mail.layout>
