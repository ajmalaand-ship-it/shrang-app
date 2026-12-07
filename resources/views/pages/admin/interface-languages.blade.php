@extends('layouts.admin')
@section('title', __('interface_admin.title'))
@section('content')
    <h1 class="sh-heading">{{ __('interface_admin.title') }}</h1>
    @if(session()->has('interface_preview'))
        <form method="post" action="{{ route('admin.interface-languages.stop') }}">
            @csrf
            <button class="sh-btn sh-btn--secondary">{{ __('interface_admin.stop') }}</button>
        </form>
    @endif
    <div class="sh-stack">
        @foreach(config('interface.locales') as $code => $language)
            <section class="sh-card sh-card--padded">
                <h2 class="sh-heading--sm">{{ __('ui.interface_language_labels.'.$language['label']) }}</h2>
                <p>{{ __('interface_admin.coverage', ['percent' => $coverage[$code]]) }}</p>
                @if($code === 'en')
                    <span class="sh-badge">{{ __('interface_admin.on') }}</span>
                @else
                    <form method="post" action="{{ route('admin.interface-languages.update', $code) }}">
                        @csrf
                        @method('PATCH')
                        <button class="sh-btn sh-btn--secondary" role="switch" aria-checked="{{ isset($enabled[$code]) ? 'true' : 'false' }}" name="enabled" value="{{ isset($enabled[$code]) ? 0 : 1 }}">
                            {{ __(isset($enabled[$code]) ? 'interface_admin.on' : 'interface_admin.off') }}
                        </button>
                    </form>
                    <form method="post" action="{{ route('admin.interface-languages.preview', $code) }}">
                        @csrf
                        <button class="sh-btn sh-btn--secondary">{{ __('interface_admin.preview') }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
@endsection
