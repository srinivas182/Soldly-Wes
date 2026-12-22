<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer (Sprint 53.7) --}}
<x-slot:footer>
<x-mail::footer>
@php($brand = app(\App\Domain\Shared\Mail\MailBrand::class))
{{ $brand->footer }}

@if ($brand->agency)
Questions? Reply to this email and {{ $brand->name }} will get back to you.
@else
Questions? Reply to this email or visit [our help centre]({{ rtrim((string) config('app.url'), '/') }}/help).
@endif

© {{ date('Y') }} {{ $brand->name }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
