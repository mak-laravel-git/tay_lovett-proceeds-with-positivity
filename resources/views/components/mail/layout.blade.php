{{--
    The frame of every email: brand header, white card, footer. It follows the website's look
    (night gradient with the brand-red edge, sky accent, ink text).

    Email clients ignore most CSS, so the design is tables with inline styles. The <style> block only adds the
    small-screen adjustments, which clients that strip it simply do without (the layout is already fluid).

    Usage:
        <x-mail.layout title="..." preheader="Short preview text shown in the inbox list.">
            ...content...
        </x-mail.layout>
--}}
@props(['title' => null, 'preheader' => null, 'reason' => null])
@php($brand = \App\Support\MailBrand::data())
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <title>{{ $title ?? $brand['name'] }}</title>
    <style>
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0; mso-table-rspace: 0; }
        img { border: 0; line-height: 100%; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
        a { color: #ed2948; }
        @media only screen and (max-width: 620px) {
            .outer { padding: 12px 8px !important; }
            .pad { padding: 24px 20px !important; }
            .head-pad { padding: 18px 20px !important; }
            .h1 { font-size: 22px !important; }
            .code { font-size: 28px !important; letter-spacing: 6px !important; }
            .btn { display: block !important; text-align: center !important; }
            .btn-cell { width: 100% !important; }
            .row-label, .row-value { display: block !important; width: 100% !important; text-align: left !important; }
            .row-label { padding-bottom: 0 !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;width:100%;background-color:#edf7fa;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0a1018;">
@if (filled($preheader))
    <!--text-skip-->
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:#edf7fa;">{{ $preheader }}{!! str_repeat('&#8204;&nbsp;', 40) !!}</div>
    <!--/text-skip-->
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#edf7fa" style="background-color:#edf7fa;">
    <tr>
        <td align="center" class="outer" style="padding:32px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">
                <tr>
                    <td style="border-radius:16px;overflow:hidden;border:1px solid #d4e7ed;background-color:#ffffff;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            {{-- Brand header --}}
                            <tr>
                                <td class="head-pad" bgcolor="#0a1018" style="padding:22px 32px;background-color:#0a1018;background-image:linear-gradient(135deg,#0a1018 0%,#142e40 55%,#b21c39 100%);border-bottom:4px solid #ed2948;">
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td valign="middle" style="padding-right:12px;">
                                                @if ($brand['logo'])
                                                    <img src="{{ $brand['logo'] }}" width="40" height="40" alt="" style="display:block;width:40px;height:40px;border-radius:12px;background-color:#ffffff;object-fit:contain;">
                                                @else
                                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td width="40" height="40" align="center" valign="middle" bgcolor="#99e5ff" style="width:40px;height:40px;border-radius:12px;background-color:#99e5ff;font-size:20px;line-height:40px;color:#0a1018;">&#10022;</td></tr></table>
                                                @endif
                                            </td>
                                            <td valign="middle">
                                                <a href="{{ $brand['home'] }}" style="display:block;font-size:15px;line-height:1.2;font-weight:800;letter-spacing:.3px;color:#ffffff;text-decoration:none;">{{ strtoupper($brand['name']) }}</a>
                                                @if ($brand['tagline'] !== '')
                                                    <span style="display:block;margin-top:3px;font-size:10px;line-height:1.2;letter-spacing:1px;color:#76d8f8;">{{ $brand['tagline'] }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            {{-- Content --}}
                            <tr>
                                <td class="pad" style="padding:36px 36px 32px;font-size:16px;line-height:1.6;color:#303b48;">
                                    {{ $slot }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                {{-- Footer --}}
                <tr>
                    <td align="center" style="padding:22px 16px 0;font-size:12px;line-height:1.6;color:#526475;">
                        @if (filled($reason))
                            <p style="margin:0 0 8px;">{{ $reason }}</p>
                        @endif
                        <p style="margin:0 0 8px;">
                            Questions? <a href="{{ $brand['contact'] }}" style="color:#437087;text-decoration:underline;">Contact us</a>@if ($brand['support_email']) or write to <a href="mailto:{{ $brand['support_email'] }}" style="color:#437087;text-decoration:underline;">{{ $brand['support_email'] }}</a>@endif.
                        </p>
                        @if ($brand['footer_text'] !== '')
                            <p style="margin:0 0 8px;">{{ $brand['footer_text'] }}</p>
                        @endif
                        <p style="margin:0;color:#9fb8c6;">&copy; {{ $brand['year'] }} {{ $brand['name'] }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
