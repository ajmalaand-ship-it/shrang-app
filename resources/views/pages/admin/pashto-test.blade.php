@extends('layouts.admin')
@section('title', 'Pashto test')
@section('content')
<h1>Pashto test</h1>
@include('pages.admin.partials.pashto-harakat-reliability')
@include('pages.admin.partials.pashto-harakat-judge')
@include('pages.admin.partials.pashto-script-test')
@include('pages.admin.partials.pashto-poem3')
@if(($threeMinute['calls']['three-minute']['status'] ?? '') === 'ready')
    <section class="sh-card" id="three-minute">
        <h2 class="sh-card__header">Three-minute check · Poem 2</h2>
        <div class="sh-card__body">
            @foreach(['three-minute' => 'Original take', 'structured-1' => 'Structured take 1', 'structured-2' => 'Structured take 2'] as $slot => $label)
                @php($take = $threeMinute['calls'][$slot] ?? null)
                @if($take)
                    <h3>{{ $label }}</h3>
                    @if($take['status'] === 'ready')
                        @php($selection = $threeMinuteRatings[$slot]['choice'] ?? null)
                        @php($parameters = $slot === 'three-minute' ? [] : ['slot' => $slot])
                        <audio controls preload="metadata" aria-label="{{ $label }}" src="{{ route('admin.pashto-test.three-minute-audio', $parameters, absolute: false) }}"></audio>
                        <form method="POST" action="{{ route('admin.pashto-test.three-minute-rating', $parameters) }}">
                            @csrf
                            <fieldset>
                                <legend>Pashto pronunciation</legend>
                                @foreach(['Good', 'OK', 'Bad'] as $rating)
                                    <button type="submit" name="choice" value="{{ $rating }}" aria-pressed="{{ $selection === $rating ? 'true' : 'false' }}"
                                        class="sh-btn sh-btn--sm {{ $selection === $rating ? 'sh-btn--primary' : 'sh-btn--outline' }}">{{ $rating }}</button>
                                @endforeach
                            </fieldset>
                        </form>
                    @else
                        <p>{{ $take['status'] === 'attempting' ? 'Audio pending.' : 'Audio unavailable.' }}</p>
                    @endif
                @endif
            @endforeach
        </div>
    </section>
@endif
@include('pages.admin.partials.pashto-sixty-test')
<details>
    <summary>Earlier test results</summary>
@if(isset($data['calls']))
    @php($statuses = array_count_values(array_column($data['calls'], 'status')))
    <p>Owner poems · {{ count($data['calls']) }} of 40 music attempts · {{ $statuses['ready'] ?? 0 }} playable · {{ $statuses['blocked'] ?? 0 }} blocked</p>
@endif
<h2>1. Pronunciation marks</h2>
@forelse($data['poems'] ?? [] as $id => $poem)
    @php($review = $reviews['marks'][$id] ?? [])
    <section class="sh-card" id="marks-{{ $id }}">
        <h3 class="sh-card__header">{{ $poem['name'] }}</h3>
        <div class="sh-card__body">
            <h4>Original</h4>
            <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $poem['original'] }}</p>
            @if(isset($poem['normalized']) && $poem['normalized'] !== $poem['original'])
                <h4>After the two approved letter substitutions</h4>
                <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $poem['normalized'] }}</p>
            @endif
            <form method="POST" action="{{ route('admin.pashto-test.save', ['marks', $id]) }}">
                @csrf
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:1rem">
                    @foreach(['flash' => 'Flash', 'pro' => 'Pro'] as $key => $label)
                        @php($version = $poem[$key] ?? null)
                        <div>
                            <h4>{{ $label }} @if($version) ({{ $version['model'] }}) @endif</h4>
                            @if($version)
                                @if(!$version['accepted'])
                                    <p>Marking failed validation or was unavailable. Showing the unmarked test text.</p>
                                @endif
                                <p lang="ps" dir="rtl" style="white-space:pre-wrap">@foreach(mb_str_split($version['text']) as $position => $codepoint){!! in_array($position, $version['added'], true) ? '<mark>'.e($codepoint).'</mark>' : e($codepoint) !!}@endforeach</p>
                            @else
                                <p>Awaiting marks.</p>
                            @endif
                            <label>Missing marks <input name="{{ $key }}_missing" type="number" min="0" required value="{{ $review[$key.'_missing'] ?? '' }}"></label>
                            <label>Wrong marks <input name="{{ $key }}_wrong" type="number" min="0" required value="{{ $review[$key.'_wrong'] ?? '' }}"></label>
                        </div>
                    @endforeach
                </div>
                <label class="sh-label">Which is better?
                    <select name="choice" required>
                        <option value="">Choose</option>
                        @foreach(['Flash better', 'Pro better', 'Same'] as $choice)
                            <option @selected(($review['choice'] ?? '') === $choice)>{{ $choice }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="sh-label">Note <textarea class="sh-textarea" name="note" maxlength="2000">{{ $review['note'] ?? '' }}</textarea></label>
                <button class="sh-btn sh-btn--primary" type="submit">Save marks review</button>
            </form>
        </div>
    </section>
@empty
    <p>Awaiting test results.</p>
@endforelse

<h2>2. Blind listening pairs</h2>
@forelse($data['pairs'] ?? [] as $id => $pair)
    @php($answer = $reviews['pairs'][$id]['choice'] ?? null)
    <section class="sh-card" id="pairs-{{ $id }}">
        <h3 class="sh-card__header">P{{ $pair['group'] }} · {{ $data['poems'][$pair['poem']]['name'] }} · Take {{ $pair['take'] }}</h3>
        <div class="sh-card__body">
            @foreach($pair['sides'] as $side => $take)
                @php($call = $data['calls'][$take] ?? [])
                <p><strong>{{ $side }}</strong> @if($answer) · {{ $call['label'] }} @endif</p>
                @if(($call['status'] ?? '') === 'ready')
                    <audio controls preload="none" aria-label="{{ $side }}" src="{{ route('admin.pashto-test.audio', [$id, $side]) }}"></audio>
                    @if($answer)
                        <details><summary>Exact prompt sent</summary><pre style="white-space:pre-wrap">{{ $call['prompt'] }}</pre></details>
                    @endif
                @elseif(($call['status'] ?? '') === 'blocked')
                    <p>Content filter ({{ $call['reason'] }}).</p>
                @elseif(($call['status'] ?? '') === 'error')
                    <p>Unavailable ({{ $call['http'] ?? 'transport error' }}).</p>
                @else
                    <p>Awaiting audio.</p>
                @endif
            @endforeach
            @if(\App\Services\PashtoTestExperiment::readyPair($data, $pair))
                @if($answer)
                    <p>Saved answer: {{ $answer }}</p>
                @else
                    <form method="POST" action="{{ route('admin.pashto-test.save', ['pairs', $id]) }}">
                        @csrf
                        <fieldset>
                            <legend>Which has better Pashto pronunciation?</legend>
                            @foreach(['A' => 'A better', 'B' => 'B better', 'Same' => 'Same'] as $key => $label)
                                <label><input type="radio" name="choice" value="{{ $key }}" required> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <button class="sh-btn sh-btn--primary" type="submit">Save and reveal</button>
                    </form>
                @endif
            @endif
        </div>
    </section>
@empty
    <p>Awaiting listening pairs.</p>
@endforelse

<h2>3. Hand-marked reference</h2>
@foreach($data['poems'] ?? [] as $id => $poem)
    <form class="sh-card" id="reference-{{ $id }}" method="POST" action="{{ route('admin.pashto-test.save', ['reference', $id]) }}">
        @csrf
        <label class="sh-card__header" for="reference-text-{{ $id }}">{{ $poem['name'] }}</label>
        <div class="sh-card__body">
            <textarea class="sh-textarea" id="reference-text-{{ $id }}" name="text" dir="rtl" lang="ps" rows="5" maxlength="16000">{{ $reviews['reference'][$id]['text'] ?? '' }}</textarea>
            <button class="sh-btn sh-btn--primary" type="submit">Save reference</button>
        </div>
    </form>
@endforeach
</details>
@endsection
