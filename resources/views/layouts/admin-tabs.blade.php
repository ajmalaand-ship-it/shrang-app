@php
    $sections = [
        'songs' => ['user-songs.index' => 'songs', 'clips.index' => 'clips', 'moderation.reports' => 'reports'],
    ];
@endphp
@foreach($sections as $section => $tabs)
    @continue(!isset($tabs[Str::after((string) request()->route()?->getName(), 'admin.')]))
    <nav class="admin-tabs" aria-label="{{ __('admin_nav.'.$section) }}">
        @foreach($tabs as $target => $label)
            <a href="{{ route('admin.'.$target) }}" @if(request()->routeIs('admin.'.$target)) aria-current="page" @endif>{{ __('admin_nav.'.$label) }}</a>
        @endforeach
    </nav>
@endforeach
