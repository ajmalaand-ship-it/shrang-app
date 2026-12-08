@php $previewLocale = request()->user()?->isAdmin() ? session('interface_preview') : null; @endphp
@if(is_string($previewLocale) && array_key_exists($previewLocale, config('interface.locales')))
    @php
        $previewProfile = \App\Services\LanguageService::interfaceProfile($previewLocale);
        $previewLanguage = ($previewProfile['preview_in_english'] ?? false) ? 'en' : $previewLocale;
        $previewLabel = __($previewProfile['preview_key'] ?? 'interface_admin.previewing',
            ['language' => $previewProfile['admin_name'] ?? $previewProfile['name']], $previewLanguage);
    @endphp
    <aside class="sh-interface-preview" dir="{{ $previewProfile['direction'] }}">
        <span>{{ $previewLabel }}</span>
        <form method="post" action="{{ route('admin.interface-languages.stop') }}">
            @csrf
            <button type="submit" class="sh-btn sh-btn--ghost">{{ __('interface_admin.exit', [], $previewLanguage) }}</button>
        </form>
    </aside>
@endif
