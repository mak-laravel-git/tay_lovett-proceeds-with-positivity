@php
    $statusLabel = match ($status) {
        'approved' => 'Approved',
        'paid' => 'Paid',
        'rejected' => 'Declined',
        default => 'Pending review',
    };
    $heading = match ($status) {
        'approved' => 'Your withdrawal was approved',
        'paid' => 'Your withdrawal was paid',
        'rejected' => 'Your withdrawal request was declined',
        default => 'We received your withdrawal request',
    };
    $preheader = match ($status) {
        'approved' => $amount.' is approved and being prepared for payout.',
        'paid' => $amount.' has been paid out.',
        'rejected' => $amount.' will not be paid out.',
        default => $amount.' is waiting for review.',
    };
@endphp
<x-mail.layout
    :title="$heading"
    :preheader="$preheader"
    :reason="'You are receiving this email because of a withdrawal on your '.$site.' account.'"
>
    <x-mail.heading>{{ $heading }}</x-mail.heading>

    @if ($status === 'approved')
        <x-mail.p>Good news: your request for {{ $amount }} was reviewed and approved. We are preparing the payout, and the amount stays set aside until it is sent. We will email you again once it is paid.</x-mail.p>
    @elseif ($status === 'paid')
        <x-mail.p>Your payout of {{ $amount }} has been sent. Depending on the payment method, it can take a little while to show up on your side.</x-mail.p>
    @elseif ($status === 'rejected')
        <x-mail.p>We reviewed your request for {{ $amount }} and could not approve it this time.</x-mail.p>
    @else
        <x-mail.p>Thanks! Your request for {{ $amount }} is in the queue and will be reviewed by our team. The amount is set aside from your available balance while we do. We will email you as soon as it moves forward.</x-mail.p>
    @endif

    <x-mail.details :rows="[
        'Amount' => $amount,
        'Pay to' => $destination,
        'Status' => $statusLabel,
        'Request' => '#'.$number,
        'Requested' => $requestedAt,
        'Paid on' => $status === 'paid' ? $paidAt : null,
        'Payment reference' => $status === 'paid' ? $reference : null,
    ]" />

    @if ($status === 'rejected')
        @if (filled($reason))
            <x-mail.notice tone="warning"><strong>Reason:</strong> {{ $reason }}</x-mail.notice>
        @endif
        @if ($refunded)
            <x-mail.notice tone="success">The {{ $amount }} was returned to your available balance, so you can request a withdrawal again.</x-mail.notice>
        @endif
        <x-mail.button :href="$withdrawalsUrl">View my withdrawals</x-mail.button>
    @elseif ($status === 'paid')
        <x-mail.notice tone="success">Keep the payment reference above. It helps if you ever need to ask about this payout.</x-mail.notice>
        <x-mail.button :href="$walletUrl">View my wallet</x-mail.button>
    @else
        <x-mail.button :href="$withdrawalsUrl">Track this request</x-mail.button>
    @endif

    <x-mail.muted>If you did not request this withdrawal, contact us immediately and change your password.</x-mail.muted>
</x-mail.layout>
