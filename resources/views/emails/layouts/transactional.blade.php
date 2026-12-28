<!doctype html>
@php($profile = \App\Services\LanguageService::interfaceProfile())
<html lang="{{ app()->getLocale() }}" dir="{{ $profile['direction'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if($profile['direction'] === 'rtl')
        <style>
            @font-face {font-family:Vazirmatn;src:url('{{ asset('css/email/vazirmatn.woff2') }}') format('woff2');font-weight:100 900}
            @font-face {font-family:'Noto Nastaliq Urdu';src:url('{{ asset('css/urdu/noto-nastaliq-urdu.woff2') }}') format('woff2')}
            [dir="rtl"] p, [dir="rtl"] li {line-height:2.1!important}
        </style>
    @endif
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
<body style="margin:0;padding:0;background:#171310;color:#2a211c;font-family:{{ app()->isLocale('hi') ? 'Inter, Noto Sans Devanagari, Mangal, Arial, Helvetica, sans-serif' : $profile['font'] }};">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#171310;padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;">
                <tr>
                    <td align="center" style="padding:0 0 20px;">
                        <img src="{{ rtrim(config('app.url'), '/') }}/favicons/shrang-mark-flat.png" width="48" height="48" alt="Shrang" style="display:block;border:0;margin:0 auto 10px;">
                        <div style="font-size:24px;font-weight:700;color:#ffffff;letter-spacing:0.4px;">{{ $profile['brand'] }}</div>
                    </td>
                </tr>
                <tr>
                    <td @if(\App\Services\LanguageService::interfaceProfile()['direction'] === 'rtl')dir="rtl" align="right"@endif style="background:#ffffff;border-radius:12px;padding:34px 32px;">
                        @if(!empty($isSample))
                            <p style="color:#a64016;font-weight:bold">{{ __('reminders.sample') }}</p>
                        @endif
                        @yield('content')

                        @isset($actionUrl)
                            @include('emails.action')
                        @endisset

                        @yield('after_action')

                        @empty($confirmationOnly)
                        <p style="margin:28px 0 0;color:#5b4b42;line-height:1.6;">{{ __('pages.mail.mail_signature') }}</p>
                        @endempty
                    </td>
                </tr>
                @empty($confirmationOnly)
                <tr>
                    <td align="center" style="padding:18px 12px 0;color:#b9aaa0;font-size:12px;line-height:1.5;">
                        {{ $profile['brand'] }} · <a href="{{ rtrim(config('app.url'), '/') }}" style="color:#e99a6c;text-decoration:none;">shrang.com</a>
                        @include('partials.mailing-address', ['emailFooter' => true])
                        @yield('footer')
                    </td>
                </tr>
                @endempty
            </table>
        </td>
    </tr>
</table>
</body>
</html>
