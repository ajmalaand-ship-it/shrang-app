@extends('layouts.admin')
@section('title', 'Lyric sync test — experimental')
@section('content')
<style>
@font-face{font-family:Vazirmatn;src:url('{{ asset('fonts/reels/Vazirmatn.ttf') }}') format('truetype');font-weight:100 900;font-display:swap}
.sync-intro,.sync-song{background:var(--sh-bg-card,#202026);border:1px solid #555;border-radius:12px;padding:20px;margin-bottom:24px;color:inherit}
.sync-song audio{display:block;width:100%;margin:12px 0}.sync-columns{display:grid;grid-template-columns:repeat(3,minmax(230px,1fr));gap:14px;direction:ltr;min-width:730px}.sync-scroll{overflow-x:auto}.sync-column{min-width:0}.sync-lines{height:400px;overflow-y:auto;border:1px solid #666;border-radius:8px;scroll-behavior:smooth}.sync-line{padding:14px;border-bottom:1px solid #555;transition:background .08s}.sync-line.is-current{background:#63421b;box-shadow:inset 0 0 0 2px #f3bd66}.sync-line p{font-family:Vazirmatn,sans-serif;font-size:21px;line-height:1.9;margin:4px 0;white-space:pre-wrap;overflow-wrap:anywhere;text-align:right}.sync-meta{font-size:13px;line-height:1.6;opacity:.85}.sync-song button,.sync-song select{padding:8px 12px;border:1px solid #777;border-radius:6px;cursor:pointer;background:#292932;color:#fff}.sync-line button{font-size:12px;padding:3px 7px}.sync-votes{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:18px}.sync-votes .is-selected{border:2px solid #f3bd66}.sync-state{min-height:24px;font-size:13px}.sync-controls{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px}
.sync-proof-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;max-width:580px}
.sync-proof-grid video{display:block;width:100%;max-height:65vh;aspect-ratio:9/16;background:#000;border-radius:8px}
.sync-preview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,220px));gap:14px}
.sync-preview-grid video{display:block;width:100%;aspect-ratio:9/16;background:#000;border-radius:8px}
.sync-template-group{margin:20px 0 28px}
.sync-design-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr));gap:14px}
.sync-design-grid figure,.sync-font-proof{margin:12px 0}
.sync-design-grid img,.sync-font-proof img{display:block;width:100%;height:auto;border-radius:8px}
</style>
<div class="sync-intro">
    <strong>EXPERIMENT ONLY — owner listening review</strong>
    <p>These are private copies of five of your ready Pashto songs. No songs, reels or generation settings are changed. Play or seek: the same audio clock drives A, B and C. A highlighted line is a timing prediction, not proof it is sung correctly.</p>
    <p>A = Gemini audio + exact known singing lyrics · B = Meta MMS forced alignment, CPU + uroman · C = even spacing within an estimated vocal window. Compare at the beginning, middle and end, then save your vote. Votes remain here after reload.</p>
</div>
<section class="sync-intro" aria-labelledby="reel-proof-heading">
    <h2 id="reel-proof-heading">Reel proof</h2>
    <div class="sync-proof-grid">
        @foreach(['ffmpeg' => 'FFmpeg (fast)', 'chromium' => 'Chromium (exact design, slow)'] as $renderer => $label)
            <div>
                <h3 id="reel-proof-{{ $renderer }}">{{ $label }}</h3>
                <video controls playsinline preload="metadata" aria-labelledby="reel-proof-{{ $renderer }}"
                    src="{{ route('admin.lyric-sync-test.reel-proof', $renderer) }}"></video>
            </div>
        @endforeach
    </div>
</section>
<section class="sync-intro" aria-labelledby="all-reel-templates">
    <h2 id="all-reel-templates">All templates</h2>
    @foreach(['song-2' => 'Song 2', 'song-4' => 'Song 4', 'song-1' => 'Song 1 · Shrang artwork'] as $songKey => $songLabel)
        <div class="sync-template-group">
            <h3>{{ $songLabel }}</h3>
            <div class="sync-preview-grid">
                @foreach(\App\Services\Reels\ReelTemplates::LYRICS as $template => $label)
                    <div>
                        <h4 id="template-{{ $songKey }}-{{ $template }}">{{ $label }}</h4>
                        @php
                            $preview = $template === 'lyric_wave'
                                ? config('reels.preview_directory')."/$songKey.mp4"
                                : config('reels.template_preview_directory')."/$songKey-$template.mp4";
                        @endphp
                        @if(is_file($preview))
                            <video controls playsinline preload="none" aria-labelledby="template-{{ $songKey }}-{{ $template }}"
                                src="{{ route('admin.lyric-sync-test.template', [$songKey, $template]) }}"></video>
                        @else
                            <p>Preview unavailable.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
    <h3>Minimal Dark · before and after</h3>
    <div class="sync-preview-grid">
        @foreach(['before' => 'Before · original', 'after' => 'After · restored layout'] as $phase => $label)
            <div>
                <h4 id="legacy-{{ $phase }}">{{ $label }}</h4>
                @if(is_file(config('reels.template_preview_directory')."/legacy-$phase.mp4"))
                    <video controls playsinline preload="none" aria-labelledby="legacy-{{ $phase }}"
                        src="{{ route('admin.lyric-sync-test.legacy-comparison', $phase) }}"></video>
                @else
                    <p>Comparison unavailable.</p>
                @endif
            </div>
        @endforeach
    </div>
</section>
<section class="sync-intro" aria-labelledby="reel-design-heading">
    <h2 id="reel-design-heading">Badge and font checks</h2>
    <div class="sync-design-grid">
        @foreach(['badge-dark' => 'Dark background · white logo', 'badge-orange' => 'Orange background · orange logo'] as $still => $label)
            @if(is_file(config('reels.template_preview_directory')."/$still.png"))
                <figure>
                    <a href="{{ route('admin.lyric-sync-test.design-still', $still) }}">
                        <img alt="{{ $label }}" loading="lazy" src="{{ route('admin.lyric-sync-test.design-still', $still) }}">
                    </a>
                    <figcaption>{{ $label }}</figcaption>
                </figure>
            @endif
        @endforeach
    </div>
    @if(is_file(config('reels.template_preview_directory').'/cinematic-fonts.png'))
        <figure class="sync-font-proof">
            <a href="{{ route('admin.lyric-sync-test.design-still', 'cinematic-fonts') }}">
                <img alt="The same Pashto title and couplet in Amiri, Noto Kufi Arabic, Noto Naskh Arabic, Noto Nastaliq Urdu and Scheherazade New"
                    loading="lazy" src="{{ route('admin.lyric-sync-test.design-still', 'cinematic-fonts') }}">
            </a>
            <figcaption>Cinematic Poster font comparison. Selected font: Scheherazade New.</figcaption>
        </figure>
    @endif
</section>
<section class="sync-intro" aria-labelledby="reel-watermark-heading">
    <h2 id="reel-watermark-heading">Watermark comparison · Song 2</h2>
    <div class="sync-preview-grid">
        @foreach(['brand' => 'Free · Made with shrang.com', 'clean' => 'Paid · Clean', 'name' => 'Paid · My name'] as $mode => $label)
            <div>
                <h3 id="watermark-{{ $mode }}">{{ $label }}</h3>
                @if(is_file(storage_path("app/private/reel-watermark-previews/$mode.mp4")))
                    <video controls playsinline preload="none" aria-labelledby="watermark-{{ $mode }}"
                        src="{{ route('admin.lyric-sync-test.watermark', $mode) }}"></video>
                @else
                    <p>Preview unavailable.</p>
                @endif
            </div>
        @endforeach
    </div>
</section>
<section class="sync-intro" aria-labelledby="lyric-wave-heading">
    <h2 id="lyric-wave-heading">Lyric Wave preview</h2>
    <div class="sync-preview-grid">
        @foreach($songs as $song)
            <div>
                <h3 id="preview-{{ $song['key'] }}">{{ ucfirst(str_replace('-', ' ', $song['key'])) }}</h3>
                @if(is_file(config('reels.preview_directory').'/'.$song['key'].'.mp4'))
                    <video controls playsinline preload="none" aria-labelledby="preview-{{ $song['key'] }}"
                        src="{{ route('admin.lyric-sync-test.lyric-wave', $song['key']) }}"></video>
                @else
                    <p>Preview unavailable.</p>
                @endif
            </div>
        @endforeach
    </div>
</section>
@foreach($songs as $song)
<section class="sync-song" id="{{ $song['key'] }}" data-song="{{ $song['key'] }}">
    <h2>{{ ucfirst(str_replace('-', ' ', $song['key'])) }} · {{ number_format($song['duration'], 1) }} seconds</h2>
    <p class="sync-meta">{{ count($song['lines']) }} known lines · {{ $song['has_diacritics'] ? 'With diacritics' : 'No diacritics' }} · Exact stored singing version; section labels are excluded from sung lines.</p>
    <audio controls preload="none" src="{{ route('admin.lyric-sync-test.audio', $song['key']) }}"></audio>
    <div class="sync-controls">
        <button type="button" data-seek="-5" aria-label="Back five seconds">−5 seconds</button>
        <button type="button" data-seek="5" aria-label="Forward five seconds">+5 seconds</button>
        <label>Speed <select class="sync-speed"><option value="0.75">0.75×</option><option value="1" selected>1×</option><option value="1.25">1.25×</option></select></label>
        <output class="sync-time" aria-label="Current playback time">0.00 s</output>
    </div>
    <div class="sync-scroll"><div class="sync-columns">
    @foreach(['A' => 'Gemini', 'B' => 'MMS forced alignment', 'C' => 'Even spacing'] as $method => $label)
        @php
            $result = $song['methods'][$method];
            $segments = $result['segments'] ?? [];
            $covered = count(array_unique(array_column($segments, 'line_id')));
        @endphp
        <div class="sync-column" data-method="{{ $method }}">
            <h3>{{ $method }} · {{ $label }}</h3>
            <p class="sync-meta">{{ $result['status'] }} · {{ $covered }}/{{ count($song['lines']) }} lines · {{ count($segments) }} occurrences
            @if(!empty($result['error_code']))<br>{{ $result['error_code'] }}@endif
            @if(isset($result['runtime_seconds']))
                <br>Runtime {{ number_format($result['runtime_seconds'], 2) }} s
            @endif
            @if($method === 'C' && isset($result['vocal_start']))<br>Window {{ number_format($result['vocal_start'], 1) }}–{{ number_format($result['vocal_end'], 1) }} s (estimated, not verified)@endif
            </p>
            <div class="sync-state">Not playing</div>
            <div class="sync-lines" tabindex="0" aria-label="{{ $method }} timing predictions">
            @foreach($song['lines'] as $line)
                @php $cues = array_values(array_filter($segments, fn ($cue) => $cue['line_id'] === $line['id'])); @endphp
                <div class="sync-line" data-line="{{ $line['id'] }}">
                    <span class="sync-meta">Line {{ $line['id'] }}
                    @if(!$cues) · Unmatched @endif
                    @foreach($cues as $cue)
                        <button type="button" data-cue-start="{{ $cue['start'] }}">{{ number_format($cue['start'], 2) }}–{{ number_format($cue['end'], 2) }} s</button>
                    @endforeach
                    </span>
                    <p dir="rtl" lang="ps">{{ $line['text'] }}</p>
                </div>
            @endforeach
            </div>
            <script type="application/json" class="sync-cues">{!! json_encode($segments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        </div>
    @endforeach
    </div></div>
    <form class="sync-votes" method="POST" action="{{ route('admin.lyric-sync-test.vote', $song['key']) }}">
        @csrf
        <strong>Which timing is best?</strong>
        @foreach(['A', 'B', 'C'] as $method)
            <button type="submit" name="method" value="{{ $method }}" class="{{ ($votes[$song['key']]['method'] ?? '') === $method ? 'is-selected' : '' }}" aria-pressed="{{ ($votes[$song['key']]['method'] ?? '') === $method ? 'true' : 'false' }}">{{ $method }} is best</button>
        @endforeach
        <span class="sync-vote-state" role="status">{{ isset($votes[$song['key']]) ? 'Saved: '.$votes[$song['key']]['method'] : 'No vote yet' }}</span>
    </form>
</section>
@endforeach
<script>
(() => {
    'use strict';
    const players = [...document.querySelectorAll('.sync-song audio')];
    document.querySelectorAll('.sync-song').forEach(section => {
        const audio = section.querySelector('audio');
        const columns = [...section.querySelectorAll('.sync-column')].map(column => ({
            column, cues: JSON.parse(column.querySelector('.sync-cues').textContent), active: '',
        }));
        function update() {
            const time = audio.currentTime || 0;
            section.querySelector('.sync-time').textContent = time.toFixed(2) + ' s';
            columns.forEach(item => {
                const ids = item.cues.filter(cue => cue.start <= time && time < cue.end).map(cue => String(cue.line_id));
                const signature = ids.join(',');
                item.column.querySelector('.sync-state').textContent = ids.length ? 'Current line: ' + ids.join(', ') : 'No line predicted at this time';
                if (signature === item.active) return;
                item.active = signature;
                item.column.querySelectorAll('.sync-line').forEach(row => row.classList.toggle('is-current', ids.includes(row.dataset.line)));
                const row = item.column.querySelector('.is-current');
                if (row) {
                    const box = item.column.querySelector('.sync-lines');
                    box.scrollTop += row.getBoundingClientRect().top - box.getBoundingClientRect().top - box.clientHeight / 3;
                }
            });
        }
        let frame = null;
        function tick() { update(); if (!audio.paused && !audio.ended) frame = requestAnimationFrame(tick); }
        audio.addEventListener('play', () => { players.forEach(other => { if (other !== audio) other.pause(); }); cancelAnimationFrame(frame); tick(); });
        ['pause', 'ended'].forEach(event => audio.addEventListener(event, () => { cancelAnimationFrame(frame); update(); }));
        ['timeupdate', 'seeked', 'loadedmetadata'].forEach(event => audio.addEventListener(event, update));
        section.querySelectorAll('[data-seek]').forEach(button => button.addEventListener('click', () => { audio.currentTime = Math.max(0, Math.min(Number.isFinite(audio.duration) ? audio.duration : Infinity, audio.currentTime + Number(button.dataset.seek))); update(); }));
        section.querySelectorAll('[data-cue-start]').forEach(button => button.addEventListener('click', () => { audio.currentTime = Number(button.dataset.cueStart); update(); }));
        section.querySelector('.sync-speed').addEventListener('change', event => { audio.playbackRate = Number(event.target.value); });
        const form = section.querySelector('.sync-votes');
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const selected = event.submitter?.value;
            if (!['A', 'B', 'C'].includes(selected)) return;
            const data = new FormData(form); data.set('method', selected);
            const state = form.querySelector('.sync-vote-state'); state.textContent = 'Saving…';
            try {
                const response = await fetch(form.action, {method: 'POST', body: data, credentials: 'same-origin', headers: {'Accept': 'application/json'}});
                if (!response.ok || response.redirected && !response.url.includes('/admin/lyric-sync-test')) throw new Error('save_failed');
                form.querySelectorAll('[name="method"]').forEach(button => { const active = button.value === selected; button.classList.toggle('is-selected', active); button.setAttribute('aria-pressed', String(active)); });
                state.textContent = 'Saved: ' + selected;
            } catch (_) { state.textContent = 'Vote not saved. Refresh and try again.'; }
        });
    });
})();
</script>
@endsection
