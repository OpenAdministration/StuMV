@props(['url'])
<tr>
<td class="header">
<table class="header-inner" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-cell" align="center">
<a href="{{ $url }}" style="display: inline-block;">
{{-- PNG, as many clients show no SVG; the alt text stands in where images are blocked --}}
<img src="{{ asset('img/logo-mail.png') }}" class="logo" width="64" height="64" alt="{{ trim($slot) }}">
</a>
</td>
</tr>
</table>
</td>
</tr>
