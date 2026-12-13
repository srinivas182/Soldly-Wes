{{-- A newsletter or monthly market update in the agency's brand (Sprint 33.5). Every value is escaped. --}}
<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F2EE;font-family:Arial,Helvetica,sans-serif;color:#1C2321;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F2EE;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:12px;overflow:hidden;">
<tr><td style="background:{{ $brand['colour'] }};padding:18px 24px;">
@if ($brand['logo_url'])<img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" height="36" style="display:block;height:36px;width:auto;max-width:220px;">@else<span style="font-size:18px;font-weight:bold;color:{{ $brand['text_on'] }};">{{ $brand['name'] }}</span>@endif
</td></tr>
<tr><td style="padding:24px 24px 8px;font-size:16px;line-height:1.55;">
@foreach ($blocks as $block)
@if ($block['type'] === 'heading')
<h1 style="margin:0 0 12px;font-size:22px;line-height:1.3;">{{ $block['text'] }}</h1>
@elseif ($block['type'] === 'text')
<p style="margin:0 0 16px;">{!! nl2br(e($block['text'])) !!}</p>
@elseif ($block['type'] === 'article')
@if ($block['title'] !== '')<h2 style="margin:8px 0 8px;font-size:18px;">{{ $block['title'] }}</h2>@endif
<p style="margin:0 0 16px;">{!! nl2br(e($block['text'])) !!}</p>
@elseif ($block['type'] === 'button' && $block['url'] !== '')
<p style="margin:8px 0 20px;"><a href="{{ $block['url'] }}" style="display:inline-block;background:{{ $brand['colour'] }};color:{{ $brand['text_on'] }};padding:12px 20px;border-radius:999px;font-weight:bold;text-decoration:none;">{{ $block['label'] }}</a></p>
@elseif ($block['type'] === 'market' && count($block['rows']) > 0)
@if ($block['title'] !== '')<h2 style="margin:8px 0 8px;font-size:18px;">{{ $block['title'] }}</h2>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;font-size:14px;">
<tr><th align="left" style="padding:6px 4px;border-bottom:1px solid #E3E0DA;">Suburb</th><th align="right" style="padding:6px 4px;border-bottom:1px solid #E3E0DA;">Median</th><th align="right" style="padding:6px 4px;border-bottom:1px solid #E3E0DA;">Sales</th></tr>
@foreach ($block['rows'] as $row)
<tr><td style="padding:6px 4px;border-bottom:1px solid #F0EDE8;">{{ $row['suburb'] ?? '' }} <span style="color:#4A5A55;">{{ $row['type'] ?? '' }}</span></td><td align="right" style="padding:6px 4px;border-bottom:1px solid #F0EDE8;">{{ $row['median'] ?? '' }}</td><td align="right" style="padding:6px 4px;border-bottom:1px solid #F0EDE8;">{{ $row['sales'] ?? '' }}</td></tr>
@endforeach
</table>
@if (! empty($block['rows'][0]['source']))<p style="margin:-8px 0 16px;font-size:12px;color:#4A5A55;">{{ $block['rows'][0]['source'] }}</p>@endif
@elseif ($block['type'] === 'listings')
@if ($block['title'] !== '')<h2 style="margin:8px 0 8px;font-size:18px;">{{ $block['title'] }}</h2>@endif
@foreach ($block['items'] as $item)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #E3E0DA;border-radius:10px;overflow:hidden;">
@if ($item['photo'])<tr><td><a href="{{ $item['url'] }}"><img src="{{ $item['photo'] }}" alt="{{ $item['address'] }}" width="550" style="display:block;width:100%;height:auto;"></a></td></tr>@endif
<tr><td style="padding:12px 14px;">
<p style="margin:0 0 4px;font-weight:bold;"><a href="{{ $item['url'] }}" style="color:#1C2321;">{{ $item['headline'] }}</a></p>
<p style="margin:0 0 4px;color:#4A5A55;">{{ $item['address'] }}</p>
<p style="margin:0;font-size:14px;"><strong>{{ $item['price'] }}</strong>@if ($item['facts'] !== '') · {{ $item['facts'] }}@endif</p>
</td></tr></table>
@endforeach
@endif
@endforeach
</td></tr>
@if ($agent)
<tr><td style="padding:0 24px 20px;font-size:14px;line-height:1.5;border-top:1px solid #F0EDE8;">
<p style="margin:16px 0 0;"><strong>{{ $agent['name'] }}</strong>@if ($agent['title'])<br>{{ $agent['title'] }}@endif<br>{{ $brand['name'] }}@if ($agent['phone'])<br>{{ $agent['phone'] }}@endif<br><a href="mailto:{{ $agent['email'] }}" style="color:#1C2321;">{{ $agent['email'] }}</a></p>
</td></tr>
@endif
<tr><td style="padding:16px 24px 24px;background:#FAF8F5;font-size:12px;line-height:1.5;color:#4A5A55;">
@foreach ($brand['legal'] as $line)<p style="margin:0 0 4px;">{{ $line }}</p>@endforeach
<p style="margin:8px 0 0;">You’re getting this because you agreed to hear from {{ $brand['name'] }}.@if ($unsubscribeUrl) <a href="{{ $unsubscribeUrl }}" style="color:#4A5A55;">Unsubscribe</a> at any time.@endif We record when this email is opened, its links are used and the homes you then look at on our site, so your agent can follow up.</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
