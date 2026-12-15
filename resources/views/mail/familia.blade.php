<!doctype html>
<html lang="{{ $sw ? 'sw' : 'en' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f3f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2933">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f7"><tr><td align="center" style="padding:20px 10px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px">
        <tr><td style="padding:20px 24px 0;font-size:20px;font-weight:bold">RehoSpace</td></tr>
        <tr><td style="padding:12px 24px 24px;font-size:16px;line-height:1.6">
            {!! $html !!}
            @if ($button)
            <p style="margin:24px 0"><a href="{{ $button['url'] }}" style="background:#1f2933;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:6px;display:inline-block">{{ $button['label'] }}</a></p>
            @endif
        </td></tr>
        <tr><td style="padding:16px 24px;border-top:1px solid #e4e7eb;font-size:13px;line-height:1.5;color:#616e7c">
            {{ $footer }}
            @if ($stop)
            <br><a href="{{ $stop }}" style="color:#616e7c">{{ $sw ? 'Acha kupokea barua pepe hizi' : 'Stop these emails' }}</a>
            @endif
            <br>RehoSpace, Morogoro, Tanzania · rehospace.com
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
