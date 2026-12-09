{!! strip_tags($greeting ?? '') !!}

@foreach ($introLines as $line)
{!! strip_tags($line) !!}

@endforeach
@isset($actionText)
{!! $actionText !!}: {!! $actionUrl !!}

@endisset
@foreach ($outroLines as $line)
{!! strip_tags($line) !!}

@endforeach
{!! strip_tags($salutation ?? '') !!}

--
{{ $brand['name'] }}
@foreach ($brand['legal'] as $line)
{!! $line !!}
@endforeach
@if ($brand['disclaimer'])
{!! $brand['disclaimer'] !!}
@endif
