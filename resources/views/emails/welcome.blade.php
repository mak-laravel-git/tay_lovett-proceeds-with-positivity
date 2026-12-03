<x-mail.layout
    :title="'Welcome to '.$site"
    preheader="Your email is verified and your account is ready."
    :reason="'You are receiving this email because you created an account on '.$site.'.'"
>
    <x-mail.heading>Welcome{{ $firstName !== '' ? ', '.$firstName : '' }}!</x-mail.heading>
    <x-mail.p>Your email address is verified and your {{ $site }} account is ready. Here is where to start:</x-mail.p>

    <x-mail.details :rows="[
        '1. Explore' => 'Browse encouraging quotes in your feed',
        '2. Earn' => 'Complete surveys and see your rewards in your wallet',
        '3. Withdraw' => 'Request a payout once you have a balance',
    ]" />

    <x-mail.button :href="$url">Open my feed</x-mail.button>

    <x-mail.p>You can follow your balance and payout requests any time in your <a href="{{ $walletUrl }}" style="color:#ed2948;font-weight:700;">wallet</a>.</x-mail.p>

    <x-mail.muted>For your safety we will always email you when something important changes on your account, such as a password change or a payout.</x-mail.muted>
</x-mail.layout>
