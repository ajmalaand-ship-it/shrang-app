@extends('layouts.admin')
@section('title', __('interface_admin.title'))
@section('content')
    <div class="admin-interface-languages sh-card">
        @foreach(config('interface.locales') as $code => $language)
            @php
                $name = $language['admin_name'] ?? $language['name'];
                $isEnabled = isset($enabled[$code]);
            @endphp
            <section class="admin-interface-languages__row">
                <h2 class="sh-heading--sm">{{ $name }}</h2>
                <span class="admin-interface-languages__coverage" title="{{ __('interface_admin.coverage', ['percent' => $coverage[$code]]) }}">{{ __('interface_admin.coverage_percent', ['percent' => $coverage[$code]]) }}</span>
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
                <form method="post" action="{{ route('admin.interface-languages.preview', $code) }}">
                    @csrf
                    <button class="sh-btn sh-btn--secondary sh-btn--sm" aria-label="{{ __('interface_admin.preview_language', ['language' => $name]) }}">{{ __('interface_admin.preview') }}</button>
                </form>
            </section>
        @endforeach
    </div>
@endsection
