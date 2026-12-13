{!! $body !!}

{{ '--' }}
{{ $sender }}
@if($address)
About: {{ $address }}
@endif
@if($listingUrl)
{{ $listingUrl }}
@endif

Reply to this email to answer. Sent through {{ \App\Support\Brand::name() }} ({{ \App\Support\Brand::domain() }}).
