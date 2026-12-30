<section id="studio-cover" class="sh-card studio-song-covers" data-change-panel
    @if(!$songCoverState['candidate'] && !$errors->has('cover_file') && !session('progress_cover')) hidden @endif>
    <button type="button" class="song-back" data-panel-back>@include('pages.studio.partials.icon', ['icon' => 'back']) <span>{{ __('workspace.back') }}</span></button>
    <div class="sh-card__body">
    @if($reelUrl)
        <div class="studio-cover-panel-preview">
            @include('pages.studio.partials.cover-art')
        </div>
    @endif
    <div class="studio-song-covers__actions">
        <form method="POST" action="{{ route('studio.cover.automatic',$clip) }}" data-free-cover @if(!$songCoverState['can_make_free']) hidden @endif>@csrf<button class="sh-btn sh-btn--primary" type="submit">{{ $songCoverState['automatic_failed'] ? __('ui.covers.new_cover') : __('ui.covers.make_free') }}</button></form>
    </div>
    <p data-cover-working @if(!$songCoverState['active'] || ($automaticPending && !$songCoverState['current'])) hidden @endif role="status">{{ __('ui.covers.painting') }}</p>
    <div data-cover-candidate hidden></div>
    <details class="studio-song-covers__advanced" data-cover-advanced>
        <summary{!! auth()->user()->isAdmin() ? ' class="sh-btn sh-btn--ghost"' : '' !!}>{{ __('ui.song_studio.upload_cover') }}</summary>
        <details data-cover-history hidden><summary{!! auth()->user()->isAdmin() ? ' class="sh-btn sh-btn--ghost"' : '' !!}>{{ __('ui.covers.previous') }}</summary><div data-cover-history-list class="studio-song-covers__history"></div></details>
        @include('pages.studio.partials.cover-legacy')
    </details>
        <form method="POST" action="{{ route('studio.cover',$clip) }}" class="song-studio-cover-form" data-new-cover-form @if($automaticPending || $freeRetry) hidden @endif>
            @csrf<input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="text_on_cover" value="none"><input type="hidden" name="quoted_cost" value="{{ $coverNewCost }}">
            <label class="sh-label" for="new-cover-description">{{ __('ui.covers.describe') }}</label><input id="new-cover-description" class="sh-input" name="visual_direction" maxlength="500" value="{{ $coverDefaults['visual_direction']??'' }}" data-ph-sensitive>
            <p>{{ __('ui.covers.keep_note') }}</p><p data-cover-price>{{ \App\Services\ArabicCount::label('ui.covers.price', ['credits'=>$coverNewCost,'balance'=>max(0,$coverSpendable-$coverNewCost)]) }}</p>
            <button type="submit" class="sh-btn sh-btn--primary sh-btn--full" data-cover-submit @disabled($coverSpendable<$coverNewCost)>{{ __('ui.covers.make_new') }}</button>
        </form>
    </div>
</section>
