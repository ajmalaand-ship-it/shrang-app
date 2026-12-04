@extends('layouts.admin')
@section('title', 'Voice test')
@section('content')
<div class="sh-card">
    <div class="sh-card__header">Voice test</div>
    <div class="sh-card__body">
        <p>Lyria 3 Clip Preview · 30-second takes · {{ $calls }} of {{ $cap }} paid calls used</p>
        @if($languages->isEmpty())
            <p>No takes are available yet.</p>
        @endif
    </div>
</div>
@foreach(['ps' => 'Pashto', 'en' => 'English'] as $language => $label)
    @if($languages->has($language))
        <section aria-labelledby="voice-language-{{ $language }}">
            <h2 id="voice-language-{{ $language }}">{{ $label }}</h2>
            @foreach($languages[$language]->groupBy('voice', preserveKeys: true) as $voice => $takes)
                <section class="sh-card" aria-labelledby="voice-{{ $language }}-{{ $voice }}" style="margin-bottom:1rem">
                    <h3 class="sh-card__header" id="voice-{{ $language }}-{{ $voice }}">{{ $takes->first()['label'] }}</h3>
                    <div class="sh-card__body">
                        <p style="white-space:pre-line">{{ $takes->first()['description'] }}</p>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 18rem),1fr));gap:1rem">
                            @foreach($takes as $id => $take)
                                <div id="{{ $id }}">
                                    <h4>Take {{ $take['take'] }}</h4>
                                    @if($take['status'] === 'ready')
                                        <audio controls preload="none" style="width:100%" aria-label="{{ $label }} {{ $take['label'] }} take {{ $take['take'] }}" src="{{ route('admin.voice-test.audio', $id) }}"></audio>
                                        <form method="POST" action="{{ route('admin.voice-test.vote', $id) }}">
                                            @csrf
                                            <fieldset>
                                                <legend>Rating</legend>
                                                @foreach($ratings as $rating => $caption)
                                                    <label style="display:block"><input type="radio" name="rating" value="{{ $rating }}" required @checked(($votes[$id]['rating'] ?? '') === $rating)> {{ $caption }}</label>
                                                @endforeach
                                            </fieldset>
                                            <label class="sh-label" for="{{ $id }}-note">Note</label>
                                            <textarea class="sh-textarea" id="{{ $id }}-note" name="note" maxlength="1000" rows="2">{{ $votes[$id]['note'] ?? '' }}</textarea>
                                            <button class="sh-btn sh-btn--primary sh-btn--sm" type="submit">Save vote</button>
                                        </form>
                                    @elseif($take['status'] === 'blocked')
                                        <p>Skipped by the content filter ({{ $take['reason'] }}).</p>
                                    @elseif($take['status'] === 'failed')
                                        <p>Unavailable ({{ $take['reason'] }}).</p>
                                    @else
                                        <p>Awaiting audio.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endforeach
        </section>
    @endif
@endforeach
@endsection
