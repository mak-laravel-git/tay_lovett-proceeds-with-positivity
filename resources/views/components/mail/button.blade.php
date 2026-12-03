{{-- A button that survives Outlook (a padded table cell, not just a styled link) plus the raw link underneath. --}}
@props(['href'])
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn-cell" style="margin:24px 0 8px;">
    <tr>
        <td bgcolor="#ed2948" style="border-radius:10px;background-color:#ed2948;">
            <a href="{{ $href }}" class="btn" style="display:inline-block;padding:14px 30px;font-size:16px;font-weight:700;line-height:1.2;color:#ffffff;text-decoration:none;border-radius:10px;">{{ $slot }}</a>
        </td>
    </tr>
</table>
<p style="margin:0 0 20px;font-size:12px;line-height:1.5;color:#526475;word-break:break-all;">Button not working? Copy this link into your browser: <a href="{{ $href }}" style="color:#437087;">{{ $href }}</a></p>
