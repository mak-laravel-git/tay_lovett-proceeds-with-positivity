{{-- A highlighted note. tone: info | success | warning | danger --}}
@props(['tone' => 'info'])
@php
    [$background, $border, $color] = match ($tone) {
        'success' => ['#e8f6f0', '#389c7a', '#1f5c47'],
        'warning' => ['#fff7e6', '#f5c26b', '#6b4a0b'],
        'danger' => ['#ffedf0', '#ff879c', '#801c31'],
        default => ['#e7f7ff', '#76d8f8', '#182c38'],
    };
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 20px;">
    <tr>
        <td bgcolor="{{ $background }}" style="padding:14px 16px;background-color:{{ $background }};border-left:4px solid {{ $border }};border-radius:8px;font-size:14px;line-height:1.6;color:{{ $color }};">{{ $slot }}</td>
    </tr>
</table>
