@props(['url'])
<tr>
<td class="header">
<table class="header-brand" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-cell">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/email/logo.png" class="logo" width="22" height="26" alt="">
<span style="vertical-align: middle;">{!! $slot !!}</span>
</a>
</td>
</tr>
</table>
</td>
</tr>
