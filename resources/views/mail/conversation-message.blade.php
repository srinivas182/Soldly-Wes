{!! $body !!}

{{ '--' }}
{{ $sender }}
@if($address)
About: {{ $address }}
@endif
@if($listingUrl)
{{ $listingUrl }}
@endif

@if(!empty($unsubscribe))
Don't want these emails? Unsubscribe: {{ $unsubscribe }}

@endif
Reply to this email to answer. Sent through {{ \App\Support\Brand::name() }} ({{ \App\Support\Brand::domain() }}).
