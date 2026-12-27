@php
    $groups = [
        'overview' => [
            'dashboard' => 'dashboard',
            'analytics' => 'analytics.index',
            'notes' => 'notes.index',
        ],
        'people' => ['users' => 'users.index'],
        'song_group' => [
            'songs' => 'user-songs.index',
            'showcase' => 'discover.index',
            'jobs' => 'jobs.index',
        ],
        'money' => [
            'payments' => 'payments.index',
            'packages' => 'packages.index',
        ],
        'ai_languages' => [
            'song-controls' => 'song-controls',
            'models' => 'ai.index',
            'library' => 'library',
            'music_lab' => 'music-lab.index',
            'languages' => 'interface-languages',
            'pronunciation' => 'pashto-pronunciation.index',
        ],
        'communication' => [
            'email' => 'email',
            'messages' => 'support.messages.index',
            'help' => 'help.articles.index',
        ],
        'settings' => [
            'settings' => 'settings.index',
            'audit' => 'audit-log.index',
        ],
    ];
    $icons = [
        'dashboard' => 'M3 3h7v10H3zM14 3h7v6h-7zM3 17h7v4H3zM14 13h7v8h-7z',
        'analytics' => 'M4 3v17h17M8 15l4-5 4 2 5-7',
        'notes' => 'M5 3h14v13l-5 5H5zM14 21v-5h5M9 8h6M9 12h4',
        'users' => 'M15 21v-2a6 6 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M17 4a4 4 0 0 1 0 7M18 14q4 1 4 7',
        'songs' => 'M9 17V5l12-2v12M9 9l12-2M9 17a3 3 0 1 1-6 0 3 3 0 1 1 6 0M21 15a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
        'showcase' => 'M12 2l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z',
        'jobs' => 'M3 12h4l3-9 4 18 3-9h4',
        'payments' => 'M2 5h20v14H2zM2 10h20M6 15h4',
        'packages' => 'M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M8 5l9 5',
        'models' => 'M10 3q1 9 9 10-8 1-9 9-1-8-9-9 8-1 9-10M19 2v6M16 5h6',
        'library' => 'M9 18V5l12-2v13M9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0M21 16a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
        'music_lab' => 'M8 3h8M10 3v6L4 19q-1 2 2 2h12q3 0 2-2L14 9V3M8 14h8',
        'languages' => 'M2 5h12M8 2v3M12 5Q10 14 3 17M5 9l6 6M12 21l5-12 5 12M14 17h6',
        'pronunciation' => 'M3 10v4M7 6v12M12 2v20M17 7v10M21 10v4',
        'email' => 'M2 5h20v14H2zM2 6l10 8 10-8',
        'messages' => 'M3 4h18v13H9l-6 4zM7 9h10M7 13h6',
        'help' => 'M3 4q4-2 9 1 5-3 9-1v15q-4-2-9 1-5-3-9-1zM12 5v15',
        'settings' => 'M3 6h4m4 0h10M3 18h10m4 0h4M11 6a2 2 0 1 1-4 0 2 2 0 1 1 4 0M17 18a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
        'audit' => 'M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v5l4 2',
    ];
    $alsoActive = [
        'songs' => ['admin.clips.*', 'admin.moderation.*'],
        'jobs' => ['admin.error-messages'],
        'payments' => ['admin.gifts.*'],
        'models' => ['admin.ai-usage.*', 'admin.lyrics-writer.*'],
        'pronunciation' => ['admin.dari-pronunciation.*'],
        'help' => ['admin.help.helper.*'],
    ];
@endphp
<aside class="admin-sidebar">
    <div class="admin-sidebar__logo">
        <a href="{{ route('admin.dashboard') }}">
            <img src="/favicons/shrang-mark-flat.png" alt="" width="32" height="32">
            <span class="sh-nav__logo-text sh-nav__logo-text--en">{{ __('ui.home.brand') }}</span>
            <span class="admin-sidebar__logo-latin">{{ __('admin_nav.admin') }}</span>
        </a>
        <button type="button" id="admin-menu" aria-controls="admin-links" aria-expanded="false">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            {{ __('admin_nav.menu') }}
        </button>
    </div>
    <div id="admin-links">
        <nav class="admin-sidebar__nav">
            @foreach($groups as $group => $items)
                <div class="admin-sidebar__section">
                    <div class="admin-sidebar__section-label">{{ __('admin_nav.'.$group) }}</div>
                    @foreach($items as $key => $target)
                        @php
                            $pattern = 'admin.'.Str::replaceEnd('.index', '', $target);
                            $active = request()->routeIs($pattern, $pattern.'.*', ...($alsoActive[$key] ?? []));
                        @endphp
                        <a href="{{ route('admin.'.$target) }}" class="admin-sidebar__link {{ $active ? 'active' : '' }}"
                           @if($active) aria-current="page" @endif>
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="{{ $icons[$key === 'song-controls' ? 'songs' : $key] }}"/></svg>
                            {{ $key === 'song-controls' ? __('songs.title') : ($key === 'library' ? __('library.title') : __('admin_nav.'.$key)) }}
                            @if($key === 'messages' && $newSupportCount)
                                <span class="sh-badge">{{ __('admin_nav.new', ['count' => $newSupportCount]) }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="admin-sidebar__footer">
            <a href="{{ route('dashboard') }}" class="admin-sidebar__link">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                {{ __('admin_nav.back') }}
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="admin-sidebar__logout">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 3H4v18h6M9 12h12m-5-5 5 5-5 5"/></svg>
                    {{ __('admin_nav.logout') }}
                </button>
            </form>
        </div>
    </div>
</aside>
<script>
(() => {
    const button = document.getElementById('admin-menu');
    const expanded = () => button.getAttribute('aria-expanded') === 'true';
    button.addEventListener('click', () => button.setAttribute('aria-expanded', String(!expanded())));
    button.closest('aside').addEventListener('keydown', event => {
        if (event.key === 'Escape' && expanded() && button.offsetWidth) {
            button.setAttribute('aria-expanded', 'false');
            button.focus();
        }
    });
    button.classList.add('ready');
})();
</script>
