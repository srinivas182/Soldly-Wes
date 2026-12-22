@props(['url'])
{{-- Sprint 53.7: the sender's logo and name above every email: the agency's own for its buyers and sellers. --}}
@php($brand = app(\App\Domain\Shared\Mail\MailBrand::class))
<tr>
<td class="header">
<a href="{{ $brand->url }}" style="display: inline-block; text-decoration: none;">
@if ($brand->logoUrl)
<img src="{{ $brand->logoUrl }}" height="36" alt="" class="logo" style="height: 36px; width: auto; max-width: 160px;">
@else
<span class="logo-initial" style="background-color: {{ $brand->colour }};">{{ $brand->initial() }}</span>
@endif
<span class="wordmark">{{ $brand->name }}</span>
</a>
</td>
</tr>
