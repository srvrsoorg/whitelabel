@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if (filled($logo ?? null))
<img src="{{ $logo }}" class="logo" alt="{{ config('app.title') }}">
@else
{{ config('app.title') }}
@endif
</a>
</td>
</tr>