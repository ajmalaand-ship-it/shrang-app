<svg @class(['studio-stroke-icon', 'sh-directional-arrow' => $icon === 'back']) width="20" height="20" viewBox="0 0 24 24"
    fill="none" stroke="#F0924F" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('music')
            <path d="M9 17V5l12-2v12M9 9l12-2"/><ellipse cx="6" cy="18" rx="3" ry="2.5"/><ellipse cx="18" cy="16" rx="3" ry="2.5"/>@break
        @case('instruments')
            <path d="M3 6h4m4 0h10M3 12h10m4 0h4M3 18h5m4 0h9"/><circle cx="9" cy="6" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="10" cy="18" r="2"/>@break
        @case('instrumental')
            <path d="M3 10v4m4-9v14m5-16v18m5-15v12m4-8v4"/>@break
        @case('vocals')
            <rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0014 0v-2m-7 9v3m-4 0h8"/>@break
        @case('isolate')
            <path d="M11 17V3q8 0 8 8"/><ellipse cx="7.5" cy="18" rx="3.5" ry="3"/>@break
        @case('video')
            <rect x="3" y="5" width="18" height="14" rx="3"/>
            <path d="m10 9 5 3-5 3z"/>
            @break
        @case('picture')
            <rect x="3" y="3" width="18" height="18" rx="3"/>
            <circle cx="8.5" cy="8.5" r="1.5"/>
            <path d="m3 17 5-4 3 3 4-5 6 6"/>
            @break
        @case('refresh')
            <path d="M20 10a8 8 0 0 0-14-4L3 9m0-5v5h5m-4 5a8 8 0 0 0 14 4l3-3m0 5v-5h-5"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('star')
            <path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>
            @break
        @case('pencil')
            <path d="m14 5 5 5M4 20l1-5L16 4a2 2 0 0 1 3 0l1 1a2 2 0 0 1 0 3L9 19z"/>
            @break
        @case('upload')
            <path d="M12 16V3m-5 5 5-5 5 5M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/>
            @break
        @case('download')
            <path d="M12 3v13m-5-5 5 5 5-5M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/>
            @break
        @case('back')
            <path d="m10 6-6 6 6 6M4 12h16"/>
            @break
        @case('rewind')
            <path d="M8 4 4 8l4 4M4 8h10a5 5 0 0 1 0 10h-3"/>
            @break
        @case('forward')
            <path d="m16 4 4 4-4 4m4-4H10a5 5 0 0 0 0 10h3"/>
            @break
        @case('warning')
            <path d="M10.3 4.6 2.7 18a2 2 0 0 0 1.7 3h15.2a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0ZM12 9v4m0 4h.01"/>
            @break
    @endswitch
</svg>
