{{-- An agency's email in its brand kit (Sprint 12.1). Built from a MailMessage's parts. --}}
<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject ?? $brand['name'] }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F2EE;font-family:{!! e($brand['font']) !!};color:#1C2321;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F2EE;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:12px;overflow:hidden;">
<tr><td style="background:{{ $brand['colour'] }};padding:20px 28px;">
@if ($brand['logo_url'])
<img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" height="40" style="display:block;height:40px;width:auto;max-width:240px;">
@else
<span style="font-family:{!! e($brand['heading_font']) !!};font-size:20px;font-weight:bold;color:{{ $brand['text_on'] }};">{{ $brand['name'] }}</span>
@endif
</td></tr>
<tr><td style="padding:28px 28px 8px;font-size:16px;line-height:1.55;">
@if (! empty($greeting))
<p style="margin:0 0 16px;font-family:{!! e($brand['heading_font']) !!};font-size:18px;font-weight:bold;">{{ $greeting }}</p>
@endif
@foreach ($introLines as $line)
<p style="margin:0 0 14px;">{{ $line }}</p>
@endforeach
@isset($actionText)
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0;"><tr><td style="background:{{ $brand['colour'] }};border-radius:8px;">
<a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 22px;font-weight:bold;font-size:16px;color:{{ $brand['text_on'] }};text-decoration:none;">{{ $actionText }}</a>
</td></tr></table>
@endisset
@foreach ($outroLines as $line)
<p style="margin:0 0 14px;">{{ $line }}</p>
@endforeach
@if (! empty($salutation))
<p style="margin:18px 0 0;">{{ $salutation }}</p>
@endif
</td></tr>
<tr><td style="padding:16px 28px 24px;font-size:12px;line-height:1.5;color:#5A615E;border-top:1px solid #ECE9E3;">
@foreach ($brand['legal'] as $line)
<div>{{ $line }}</div>
@endforeach
@if ($brand['disclaimer'])
<div style="margin-top:8px;">{{ $brand['disclaimer'] }}</div>
@endif
@isset($actionText)
<div style="margin-top:8px;">If the button doesn't work, copy this link into your browser: <a href="{{ $actionUrl }}" style="color:#5A615E;word-break:break-all;">{{ $displayableActionUrl }}</a></div>
@endisset
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
