@extends('layouts.admin')
@section('title', __('interface_admin.title'))
@section('content')
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>

@php
    $menuLinks = [
        'availability' => route('admin.interface-languages', ['section' => 'availability']),
        'coverage' => route('admin.interface-languages', ['section' => 'coverage']),
        'previews' => route('admin.interface-languages', ['section' => 'previews']),
    ];
    $currentSection = is_string(request('section')) && isset($menuLinks[request('section')])
        ? request('section')
        : ('availability');
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
    <div class="admin-interface-languages sh-card">
        @foreach(config('interface.locales') as $code => $language)
            @php
                $name = $language['admin_name'] ?? $language['name'];
                $isEnabled = isset($enabled[$code]);
            @endphp
            <section class="admin-interface-languages__row">
                <h2 class="sh-heading--sm">{{ $name }}</h2>
                <span @if($currentSection !== 'coverage') hidden @endif class="admin-interface-languages__coverage" title="{{ __('interface_admin.coverage', ['percent' => $coverage[$code]]) }}">{{ __('interface_admin.coverage_percent', ['percent' => $coverage[$code]]) }}</span>
                <div @if($currentSection !== 'availability') hidden @endif>
                @if($code === 'en')
                    <button type="button" class="admin-interface-languages__switch" role="switch" aria-checked="true" aria-label="{{ __('interface_admin.availability', ['language' => $name]) }}" disabled>{{ __('interface_admin.on') }}</button>
                @else
                    <form method="post" action="{{ route('admin.interface-languages.update', $code) }}"
                          @unless($isEnabled) data-enable-confirm="{{ __('interface_admin.confirm_enable', ['language' => $name]) }}" onsubmit="return window.confirm(this.dataset.enableConfirm)" @endunless>
                        @csrf
                        @method('PATCH')
                        <button class="admin-interface-languages__switch" role="switch" aria-checked="{{ $isEnabled ? 'true' : 'false' }}"
                                aria-label="{{ __('interface_admin.availability', ['language' => $name]) }}" name="enabled" value="{{ $isEnabled ? 0 : 1 }}">
                            {{ __($isEnabled ? 'interface_admin.on' : 'interface_admin.off') }}
                        </button>
                    </form>
                @endif
                </div>
                <form @if($currentSection !== 'previews') hidden @endif method="post" action="{{ route('admin.interface-languages.preview', $code) }}">
                    @csrf
                    <button class="sh-btn sh-btn--secondary sh-btn--sm" aria-label="{{ __('interface_admin.preview_language', ['language' => $name]) }}">{{ __('interface_admin.preview') }}</button>
                </form>
            </section>
        @endforeach
    </div>
</x-admin.side-menu>
@endsection
