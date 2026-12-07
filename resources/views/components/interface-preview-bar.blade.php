@php($previewLocale = request()->user()?->isAdmin() ? session('interface_preview') : null)
@if(is_string($previewLocale) && array_key_exists($previewLocale, config('interface.locales')))
    <aside class="sh-interface-preview" dir="{{ $previewLocale === 'ur' ? 'rtl' : 'ltr' }}">
        <span>{{ $previewLocale === 'ur' ? __('interface_admin.urdu_preview', [], 'ur') : __('interface_admin.previewing', ['language' => __('interface_admin.languages.'.$previewLocale, [], 'en')], 'en') }}</span>
        <form method="post" action="{{ route('admin.interface-languages.stop') }}">
            @csrf
            <button type="submit" class="sh-btn sh-btn--ghost">{{ __('interface_admin.exit', [], $previewLocale === 'ur' ? 'ur' : 'en') }}</button>
        </form>
    </aside>
@endif
