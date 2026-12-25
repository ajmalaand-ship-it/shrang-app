@extends('layouts.admin')
@section('title', __('admin_nav.music_lab'))
@section('content')
@unless(isset($approval))
<a class="sh-btn sh-btn--primary" href="{{ route("admin.pop") }}">{{ __("pop.title") }}</a>
<a class="sh-btn sh-btn--primary" href="{{ route("admin.lyria-test") }}">{{ __("lyria-test.title") }}</a>
@endunless
<a class="sh-btn sh-btn--primary" dir="rtl" lang="ps" href="{{ route("admin.listen") }}">{{ __("listening.title", [], "ps") }}</a>
<a class="sh-btn" href="{{ route('admin.narration') }}">{{ __('narration.name') }}</a>
@php
    $links = [
        'lab_new' => route('admin.music-lab.index'),
        'lab_library' => route('admin.music-lab.index', ['section' => 'lab_library']),
    ];
@endphp
<style>
.lab-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(175px,100%),1fr));gap:14px}
.lab-stack{display:grid;gap:18px;min-width:0;overflow-wrap:anywhere}
.lab-stack :is(input:not([type=checkbox]),textarea,select,audio){width:100%;min-width:0;max-width:100%}
.lab-stack label{display:grid;gap:7px;min-width:0}
.lab-stack .lab-toggle{display:flex;align-items:center;gap:10px;min-height:40px}
.lab-stack fieldset{border:1px solid #453c36;border-radius:14px;min-width:0;padding:14px}
.lab-stack pre{white-space:pre-wrap;overflow-wrap:anywhere;max-height:30rem;overflow:auto;padding:14px;background:#0003;border-radius:12px}
.lab-stack article{border-top:1px solid #453c36;padding-top:18px}
.lab-stack h3,.lab-stack p{margin:0}
.lab-stack summary{cursor:pointer;color:var(--sh-orange-light);padding:12px 0}
form.lab-stack:has(option[value="ps"]:checked) [data-lab-group="pop"],
form.lab-stack:not(:has(option[value="ps"]:checked)) [data-lab-group="ps"]{display:none}
.lab-stack button{justify-self:start}
</style>
<x-admin.side-menu :links="$links" :section="$section">
<div class="lab-stack">
    <p class="sh-text-muted">{{ __('music_lab.private') }}</p>
    @if($errors->any())
        <div role="alert" class="sh-notice sh-notice--danger">{{ $errors->first() }}</div>
    @endif
    @if(isset($approval))
        <h3>{{ __('music_lab.check') }}</h3>
        <p dir="auto">{{ $input['title'] }}</p>
        <p>{{ \App\Services\AI\ElevenLabsHelper::LAB_LANGUAGES[$input['language']] }} · {{ __('music_lab.seconds', ['count' => $input['seconds']]) }}</p>
        <p>{{ collect($input['helpers'])->map(fn ($key) => __('music_lab.'.$key))->join(' · ') ?: __('music_lab.none') }}</p>
        @if(in_array('harakat', $input['helpers'], true))<p>{{ __('music_lab.mark_cost') }}</p>@endif
        <strong>{{ __('music_lab.price', ['cost' => $cost]) }}</strong>
        <form method="post" action="{{ route('admin.music-lab.make') }}">
            @csrf
            <input type="hidden" name="approval" value="{{ $approval }}">
            <button class="sh-btn sh-btn--primary" name="confirm" value="yes">{{ __('music_lab.confirm') }}</button>
            <a class="sh-btn sh-btn--ghost" href="{{ $links[$section] }}">{{ __('music_lab.cancel') }}</a>
        </form>
    @elseif($section === 'lab_new')
        <form method="post" action="{{ route('admin.music-lab.review') }}" class="lab-stack">
            @csrf
            <input type="hidden" name="submission" value="{{ Str::uuid() }}">
            <label>{{ __('music_lab.title') }}<input class="sh-input" name="title" dir="auto" maxlength="120" required value="{{ old('title') }}"></label>
            <div class="lab-grid">
                <label>{{ __('music_lab.language') }}<select class="sh-input" name="language">
                    @foreach(\App\Services\AI\ElevenLabsHelper::LAB_LANGUAGES as $code => $name)
                        <option value="{{ $code }}" @selected(old('language', 'ps') === $code)>{{ $name }}</option>
                    @endforeach
                </select></label>
                <label>{{ __('music_lab.provider') }}<select class="sh-input" name="provider"><option value="elevenlabs">ElevenLabs</option></select></label>
                <label>{{ __('music_lab.length') }}
                    <select class="sh-input" name="seconds">
                        @foreach(\App\Services\AI\ElevenLabsHelper::DURATIONS as $seconds)
                            <option value="{{ $seconds }}" @selected(old('seconds', 60) == $seconds)>{{ $seconds >= 300 ? __('music_lab.'.($seconds === 360 ? 'six' : 'five')) : __('music_lab.seconds', ['count' => $seconds]) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>{{ __('music_lab.lyrics') }}<textarea rows="8" name="lyrics" maxlength="12000" class="sh-input" style="height:auto;line-height:1.9" dir="auto" required>{{ old('lyrics') }}</textarea></label>
            <fieldset>
                <legend>{{ __('music_lab.options') }}</legend>
                @foreach(array_unique([...\App\Services\AI\ElevenLabsHelper::OPTIONS, ...\App\Services\AI\ElevenLabsHelper::POP_OPTIONS]) as $key)
                    <label class="lab-toggle" @if(!in_array($key, ['sections', 'adherence'], true)) data-lab-group="{{ $key === 'modern_pop' ? 'pop' : 'ps' }}" @endif><input type="checkbox" name="helpers[]" value="{{ $key }}" @checked((!old('submission') && !in_array($key, ['harakat', 'modern_pop'], true)) || in_array($key, (array) old('helpers', []), true))>{{ __('music_lab.'.$key) }}</label>
                @endforeach
                <small data-lab-group="ps" class="sh-text-muted">{{ __('music_lab.plain') }}</small>
            </fieldset>
            <button class="sh-btn sh-btn--primary">{{ __('music_lab.make') }}</button>
        </form>
    @else
        @isset($detail)<a href="{{ $links['lab_library'] }}">{{ __('music_lab.back') }}</a>@endisset
        @forelse($songs as $song)
            <article class="lab-stack" data-lab-status="{{ $song->status }}">
                <h3 dir="auto">{{ $song->title }}</h3>
                <small class="sh-text-muted">{{ $song->created_at->format('M j, Y H:i') }} @if($song->status !== 'pending') · {{ gmdate('i:s', $song->measured_seconds ?? $song->seconds) }} · ElevenLabs @endif</small>
                @if($song->status === 'pending' && isset($detail))
                    <p role="status" id="lab-progress">{{ __('music_lab.creating') }}</p>
                    <script type="module">
                        const notice = document.getElementById('lab-progress');
                        const start = Date.now();
                        async function check() {
                            try {
                                const result = await fetch(location.href, {cache: 'no-store'});
                                if (!result.ok || result.redirected) throw new Error();
                                const doc = new DOMParser().parseFromString(await result.text(), 'text/html');
                                const article = doc.querySelector('[data-lab-status]');
                                if (!article) throw new Error();
                                if (article.dataset.labStatus !== 'pending') {
                                    notice.closest('article').replaceWith(article);
                                    return;
                                }
                            } catch {
                                notice.textContent = @js(__('music_lab.delay'));
                            }
                            if (Date.now() - start < 660000) setTimeout(check, 3000);
                            else notice.textContent = @js(__('music_lab.delay'));
                        }
                        setTimeout(check, 2000);
                    </script>
                @elseif($song->status === 'ready')
                    <audio controls preload="none" aria-label="{{ $song->title }}" src="{{ route('admin.music-lab.audio', $song) }}"></audio>
                @elseif(in_array($song->status, ['failed', 'refused'], true))
                    @php($failure = \App\Services\AI\MusicLabFailure::forSong($song))
                    <div role="status">
                        <strong>{{ __('music_lab.failure.'.$failure['reason']) }}</strong>
                        <p>{{ __('music_lab.no_retry') }}</p>
                        <small class="sh-text-muted">
                            @foreach($failure['fields'] as $field => $value)
                                <code>{{ $field }}={{ $value }}</code><br>
                            @endforeach
                        @if(!empty($failure['withheld'])){{ __('music_lab.withheld') }}@endif
                        </small>
                    </div>
                @else
                    <p role="status">{{ __('music_lab.'.$song->status) }}</p>
                @endif
                @if($song->status === 'pending')
                    @unless(isset($detail))<a href="{{ route('admin.music-lab.show', $song) }}">{{ __('music_lab.open_voice') }}</a>@endunless
                @elseif(isset($detail))
                    <details><summary>{{ __('music_lab.lyrics') }}</summary><pre dir="auto">{{ $song->source }}</pre></details>
                    <details open><summary>{{ __('music_lab.show') }}</summary>
                        @if($json !== null)
                            @if($song->language === 'ps' && preg_match('/[\x{064B}-\x{0652}]/u', implode('', array_column(json_decode($json, true)['composition_plan']['chunks'] ?? [], 'text'))))
                                <p>{{ __('music_lab.marked') }}</p>
                            @endif
                            <pre dir="ltr">{{ $json }}</pre>@else<p>{{ __('music_lab.unavailable') }}</p>@endif
                    </details>
                @else
                    <a href="{{ route('admin.music-lab.show', $song) }}">{{ __('music_lab.show') }}</a>
                @endif
            </article>
        @empty
            <p>{{ __('music_lab.empty') }}</p>
        @endforelse
        @unless(isset($detail)){{ $songs->links() }}@endunless
    @endif
</div>
</x-admin.side-menu>
@endsection
