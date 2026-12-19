@if($songs->isNotEmpty())
    <section class="sh-card" style="margin-block:2rem;padding:1.25rem">
        <h2 class="sh-heading--sm">{{ $heading }}</h2>
        <ul style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr));gap:.75rem;list-style:none;padding:0;margin:1rem 0 0">
            @foreach($songs as $song)
                <li style="min-width:0">
                    <a data-song-link href="{{ \App\Services\InterfaceLinks::playerCanonical($song) }}"
                       lang="{{ str_replace('_', '-', $song->language) }}" class="sh-song-text"
                       style="display:block;overflow-wrap:anywhere;text-decoration:underline;text-underline-offset:.25em;padding-block:.5rem">
                        <bdi>{{ $song->public_display_title }}</bdi>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
