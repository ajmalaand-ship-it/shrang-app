<!doctype html>
<html lang="{{ \App\Services\LanguageService::usesTranslatedInterface() ? app()->getLocale() : 'en' }}"@if(\App\Services\LanguageService::usesTranslatedInterface()) dir="{{ \App\Services\LanguageService::interfaceProfile()['direction'] }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if(app()->isLocale('hi'))
        <style>
            @font-face {
                font-family: 'Noto Sans Devanagari';
                src: url('{{ asset('css/hindi/noto-sans-devanagari.woff2') }}') format('woff2');
                font-weight: 400 700;
                font-display: swap;
            }
        </style>
    @endif
    <title>{{ \App\Services\LanguageService::usesTranslatedInterface() ? (isset($subjectKey) ? \App\Services\ArabicCount::label($subjectKey, $subjectParameters ?? []) : ($subjectLine ?? __('ui.home.brand'))) : ($subjectLine ?? 'Shrang') }}</title>
</head>
<body style="margin:0;padding:0;background:#171310;color:#2a211c;font-family:{{ app()->isLocale('hi') ? 'Inter, Noto Sans Devanagari, Mangal, Arial, Helvetica, sans-serif' : 'Arial,Helvetica,sans-serif' }};">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#171310;padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;">
                <tr>
                    <td align="center" style="padding:0 0 20px;">
                        <img src="{{ rtrim(config('app.url'), '/') }}/favicons/shrang-mark-flat.png" width="48" height="48" alt="{{ __('ui.home.brand') }}" style="display:block;border:0;margin:0 auto 10px;">
                        <div style="font-size:24px;font-weight:700;color:#ffffff;letter-spacing:0.4px;">{{ __('ui.home.brand') }}</div>
                    </td>
                </tr>
                <tr>
                    <td @if(\App\Services\LanguageService::interfaceProfile()['direction'] === 'rtl')dir="rtl" align="right"@endif style="background:#ffffff;border-radius:12px;padding:34px 32px;">
                        @yield('content')

                        @isset($actionUrl)
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:26px 0;">
                                <tr>
                                    <td style="background:#e86f2a;border-radius:8px;">
                                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 22px;color:#ffffff;text-decoration:none;font-weight:700;">{{ $actionText }}</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 22px;color:#76655b;font-size:12px;line-height:1.5;word-break:break-all;">{{ __('pages.mail.mail_fallback') }}<br><a href="{{ $actionUrl }}" style="color:#b84f18;">{{ $actionUrl }}</a></p>
                        @endisset

                        @yield('after_action')

                        <p style="margin:28px 0 0;color:#5b4b42;line-height:1.6;">{{ __('pages.mail.mail_signature') }}</p>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:18px 12px 0;color:#b9aaa0;font-size:12px;line-height:1.5;">
                        {{ __('ui.home.brand') }} · <a href="{{ rtrim(config('app.url'), '/') }}" style="color:#e99a6c;text-decoration:none;">shrang.com</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
