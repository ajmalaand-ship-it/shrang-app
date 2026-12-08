@php $previewLocale = request()->user()?->isAdmin() ? session('interface_preview') : null; @endphp
@if(is_string($previewLocale) && array_key_exists($previewLocale, config('interface.locales')))
    @php
        $previewLabel = match ($previewLocale) {
            'fa', 'ar', 'hi' => __('interface_admin.previewing', [], $previewLocale),
            'ur' => __('interface_admin.urdu_preview', [], 'ur'),
            default => __('interface_admin.previewing', ['language' => __('interface_admin.languages.'.$previewLocale, [], 'en')], 'en'),
        };
    @endphp
    <aside class="sh-interface-preview" dir="{{ in_array($previewLocale, ['ur', 'fa', 'ar'], true) ? 'rtl' : 'ltr' }}">
        <span>{{ $previewLabel }}</span>
        <form method="post" action="{{ route('admin.interface-languages.stop') }}">
            @csrf
            <button type="submit" class="sh-btn sh-btn--ghost">{{ __('interface_admin.exit', [], in_array($previewLocale, ['ur', 'fa', 'ar', 'hi'], true) ? $previewLocale : 'en') }}</button>
        </form>
    </aside>
@endif
