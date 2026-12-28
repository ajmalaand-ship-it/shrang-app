<table role="presentation" cellspacing="0" cellpadding="0" style="margin:22px 0 12px">
    <tr><td style="background:#e86f2a;border-radius:8px">
        <a data-mail-button @if($actionUrl) href="{{ $actionUrl }}" @else aria-disabled="true" @endif style="display:inline-block;padding:13px 22px;color:#211914;text-decoration:none;font-weight:700">{{ $actionText }}</a>
    </td></tr>
</table>
@if($actionUrl)
<p style="margin:0 0 22px;color:#76655b;font-size:13px;line-height:1.65;word-break:break-all">@empty($confirmationOnly){{ __('pages.mail.mail_fallback') }}<br>@endempty
<a dir="ltr" href="{{ $actionUrl }}" style="color:#b84f18;overflow-wrap:anywhere">{{ $actionUrl }}</a></p>
@endif
