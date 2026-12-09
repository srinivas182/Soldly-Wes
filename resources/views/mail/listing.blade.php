{{-- A listing email in the brand kit and the agency's email template (Sprint 12.2). --}}
<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $moment }}: {{ $listing['address'] }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F2EE;font-family:{!! e($brand['font']) !!};color:#1C2321;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F2EE;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:12px;overflow:hidden;">
<tr><td style="background:{{ $brand['colour'] }};padding:18px 24px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td>@if ($brand['logo_url'])<img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" height="36" style="display:block;height:36px;width:auto;max-width:220px;">@else<span style="font-family:{!! e($brand['heading_font']) !!};font-size:18px;font-weight:bold;color:{{ $brand['text_on'] }};">{{ $brand['name'] }}</span>@endif</td>
<td align="right" style="font-size:13px;font-weight:bold;letter-spacing:1px;color:{{ $brand['text_on'] }};text-transform:uppercase;">{{ $moment }}</td>
</tr></table>
</td></tr>
@if (! empty($listing['photos']))
<tr><td><a href="{{ $listing['url'] }}"><img src="{{ $listing['photos'][0] }}" alt="{{ $listing['address'] }}" width="600" style="display:block;width:100%;height:auto;"></a></td></tr>
@if ($layout->preset === 'hero' && count($listing['photos']) > 1)
<tr><td style="padding:4px 0 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
@foreach (array_slice($listing['photos'], 1, 2) as $photo)
<td width="50%" style="padding:{{ $loop->first ? '0 2px 0 0' : '0 0 0 2px' }};"><img src="{{ $photo }}" alt="" width="298" style="display:block;width:100%;height:auto;"></td>
@endforeach
</tr></table></td></tr>
@endif
@endif
<tr><td style="padding:24px 24px 8px;font-size:16px;line-height:1.55;">
@if ($intro)
<p style="margin:0 0 16px;">{{ $intro }}</p>
@endif
<p style="margin:0 0 6px;font-family:{!! e($brand['heading_font']) !!};font-size:20px;font-weight:bold;line-height:1.3;">{{ $listing['headline'] }}</p>
<p style="margin:0 0 10px;color:#4A5A55;">{{ $listing['address'] }}</p>
@foreach ($layout->slots as $slot)
@if ($slot === 'price')
<p style="margin:0 0 10px;font-size:18px;font-weight:bold;color:{{ $brand['colour'] }};">{{ $listing['price'] }}</p>
@elseif ($slot === 'facts' && $listing['facts'] !== '')
<p style="margin:0 0 10px;">{{ $listing['facts'] }}</p>
@elseif ($slot === 'description' && $listing['description'] !== '')
<p style="margin:0 0 14px;">{{ $listing['description'] }}</p>
@elseif ($slot === 'agent' && $agent)
<p style="margin:14px 0;padding-top:12px;border-top:1px solid #ECE9E3;font-size:14px;"><strong>{{ $agent['name'] }}</strong>@if ($agent['title']), {{ $agent['title'] }}@endif<br>@if ($agent['phone']){{ $agent['phone'] }} · @endif<a href="mailto:{{ $agent['email'] }}" style="color:{{ $brand['colour'] }};">{{ $agent['email'] }}</a></p>
@endif
@endforeach
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:18px 0 22px;"><tr><td style="background:{{ $brand['colour'] }};border-radius:8px;">
<a href="{{ $listing['url'] }}" style="display:inline-block;padding:13px 22px;font-weight:bold;font-size:16px;color:{{ $brand['text_on'] }};text-decoration:none;">{{ $layout->text('cta') }}</a>
</td></tr></table>
</td></tr>
<tr><td style="padding:16px 24px 24px;font-size:12px;line-height:1.5;color:#5A615E;border-top:1px solid #ECE9E3;">
@foreach ($brand['legal'] as $line)
<div>{{ $line }}</div>
@endforeach
@if ($brand['disclaimer'])
<div style="margin-top:8px;">{{ $brand['disclaimer'] }}</div>
@endif
@if ($unsubscribeUrl)
<div style="margin-top:8px;">You're getting this because you agreed to hear from {{ $brand['name'] }}. <a href="{{ $unsubscribeUrl }}" style="color:#5A615E;">Unsubscribe</a> at any time.</div>
@endif
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
