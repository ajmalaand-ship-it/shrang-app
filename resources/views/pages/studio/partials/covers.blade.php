@php
$coverText = [...__('ui.covers'), 'retry_free' => __('ui.covers.retry_free', [], 'en')];
$coverDefaults = session('progress_cover', []);
@endphp
<section id="studio-cover" class="studio-song-covers" data-cover-widget data-status-url="{{ route('studio.clip.status',$clip) }}" data-state='@json([...$songCoverState, 'cost'=>$coverNewCost, 'spendable'=>$coverSpendable])' data-labels='@json($coverText)'>
    <figure class="studio-song-covers__art">
        <img data-selected-cover @if($songCoverState['current']) src="{{ $songCoverState['current']['url'] }}" @endif alt="{{ __('ui.covers.art') }}" @if(!$songCoverState['current']) hidden @endif>
        <div data-cover-placeholder @if($songCoverState['current']) hidden @endif><img src="{{ asset('images/default-reel-bg.png') }}" alt=""><p>{{ __('ui.studio.no_cover_yet') }}</p></div>
        <figcaption data-made-for-song @if(!($songCoverState['current']['made_for_song']??false)) hidden @endif>{{ __('ui.covers.made_for_song') }}</figcaption>
    </figure>
    <div class="studio-song-covers__actions"><button type="button" class="sh-btn sh-btn--ghost" data-new-cover @disabled($songCoverState['active'])>{{ __('ui.covers.new_cover') }}<span data-cover-button-cost> · {{ $coverNewCost===0 ? __('ui.pricing_live.free') : __('ui.pricing_live.credits',['credits'=>$coverNewCost]) }}</span></button>
        <form method="POST" action="{{ route('studio.cover.automatic',$clip) }}" data-free-cover @if(!$songCoverState['can_make_free']) hidden @endif>@csrf<button class="sh-btn sh-btn--primary" type="submit">{{ $songCoverState['automatic_failed'] ? __('ui.covers.retry_free', [], 'en') : __('ui.covers.make_free') }}</button></form>
    </div>
    <p data-cover-failure @if(!$songCoverState['automatic_failure_message']) hidden @endif role="status">{{ $songCoverState['automatic_failure_message'] }}</p>
    <a data-cover-failure-help @if($songCoverState['automatic_failure_help_url'] ?? null) href="{{ $songCoverState['automatic_failure_help_url'] }}" @else hidden @endif>{{ __('help.how_to_fix') }}</a>
    <p data-cover-working @if(!$songCoverState['active']) hidden @endif role="status">{{ __('ui.covers.painting') }}</p>
    <div data-cover-candidate hidden></div>
    <details data-cover-history><summary>{{ __('ui.covers.previous') }}</summary><div data-cover-history-list class="studio-song-covers__history"></div></details>
    <details class="studio-song-covers__advanced"><summary>{{ __('ui.covers.other_options') }}</summary>@include('pages.studio.partials.cover-legacy')</details>
    <dialog id="new-cover-sheet" class="studio-song-covers__sheet" aria-labelledby="new-cover-title">
        <button type="button" class="studio-song-covers__close" data-cover-close aria-label="{{ __('ui.covers.close') }}">×</button>
        <h2 id="new-cover-title">{{ __('ui.covers.new_cover') }}</h2>
        <form method="POST" action="{{ route('studio.cover',$clip) }}" data-new-cover-form>
            @csrf<input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="text_on_cover" value="none"><input type="hidden" name="quoted_cost" value="{{ $coverNewCost }}">
            <fieldset><legend>{{ __('ui.covers.style') }}</legend><div class="studio-song-covers__chips">@foreach(['painting','watercolor','illustration','photo_like','minimal','folk_art'] as $style)<label><input type="radio" name="style" value="{{ $style }}" @checked(($coverDefaults['style']??'painting')===$style)><span>{{ __('ui.covers.styles.'.$style) }}</span></label>@endforeach</div></fieldset>
            <fieldset><legend>{{ __('ui.covers.mood') }}</legend><div class="studio-song-covers__chips">@foreach(['warm','calm','sad','joyful','dramatic','night'] as $mood)<label><input type="radio" name="mood" value="{{ $mood }}" @checked(($coverDefaults['mood']??'warm')===$mood)><span>{{ __('ui.covers.moods.'.$mood) }}</span></label>@endforeach</div></fieldset>
            <label class="sh-label" for="new-cover-description">{{ __('ui.covers.describe') }}</label><input id="new-cover-description" class="sh-input" name="visual_direction" maxlength="500" value="{{ $coverDefaults['visual_direction']??'' }}" data-ph-sensitive>
            <p>{{ __('ui.covers.keep_note') }}</p><p data-cover-price>{{ __('ui.covers.price',['credits'=>$coverNewCost,'balance'=>max(0,$coverSpendable-$coverNewCost)]) }}</p>
            <button type="submit" class="sh-btn sh-btn--primary sh-btn--full" data-cover-submit @disabled($coverSpendable<$coverNewCost)>{{ __('ui.covers.make_new') }}</button>
        </form>
    </dialog>
</section>
