{{-- A label/value summary. rows: ['Amount' => '$12.50', 'Status' => 'Paid']. Empty values are skipped. --}}
@props(['rows' => []])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 20px;border:1px solid #d4e7ed;border-radius:12px;border-collapse:separate;">
    @foreach (array_filter($rows, fn ($value) => filled($value)) as $label => $value)
        <tr>
            <td class="row-label" width="38%" valign="top" style="padding:12px 16px;{{ $loop->first ? '' : 'border-top:1px solid #e7f3f7;' }}font-size:13px;line-height:1.5;color:#526475;">{{ $label }}</td>
            <td class="row-value" valign="top" align="right" style="padding:12px 16px;{{ $loop->first ? '' : 'border-top:1px solid #e7f3f7;' }}font-size:14px;line-height:1.5;font-weight:700;color:#0a1018;word-break:break-word;">{{ $value }}</td>
        </tr>
    @endforeach
</table>
