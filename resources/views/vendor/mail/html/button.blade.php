@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php($brand = $brandButton ?? \App\Services\Branding\ButtonColor::for(null))
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button" target="_blank" rel="noopener" style="background-color: {{ $brand['background'] }}; border-color: {{ $brand['background'] }}; border-style: solid; border-width: 10px 22px; color: {{ $brand['text'] }}; font-weight: bold;">{{ $slot }}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
