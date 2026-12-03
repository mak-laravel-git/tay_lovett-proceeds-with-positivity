<x-mail.layout title="Mailgun test" preheader="If you can read this, queued delivery works.">
    <x-mail.heading>It works</x-mail.heading>
    <x-mail.p>This is a test message from {{ $site }}. If you can read it, the queued Mailgun delivery works and the email design renders in your mail app.</x-mail.p>
    <x-mail.button :href="url('/')">Open {{ $site }}</x-mail.button>
</x-mail.layout>
