<div id="studio-main-asset" class="ws-song">
    @include('pages.studio.partials.studio-player', ['reelUrl' => null])
    <header class="ws-head">
        <div>
            <h1 class="studio-hero__title{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto">{{ $displayTitle }}</h1>
            @include('pages.studio.partials.version-label')
        <ul class="studio-detail-labels">
            <li>{{ $langLabel }}</li>
            @if($typeLabel !== __('ui.media_display.song')) <li>{{ $typeLabel }}</li> @endif
            @if($durationLabel) <li>{{ $durationLabel }}</li> @endif
            @if($songStyle) <li>{{ $songStyle }}</li> @endif
            @if($songVoice) <li>{{ $songVoice }}</li> @endif
            @if($clip->created_at) <li>{{ \App\Services\InterfaceFormat::date($clip->created_at, 'M j, Y') }}</li> @endif
        </ul>
        @if(!empty($automaticChoice))
            @include('pages.studio.partials.automatic',['choice'=>$automaticChoice])
        @endif

        </div>
        <details class="ws-menu">
            <summary aria-label="{{ __('ui.song_studio.more') }}">•••</summary>
            <div class="sh-card">
            <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-song-edit aria-controls="song-title-form" aria-expanded="{{ $errors->has('title') ? 'true' : 'false' }}" aria-label="{{ __('ui.song_studio.rename') }}">@include('pages.studio.partials.icon', ['icon' => 'pencil'])</button>
    @if($canSetAdminSongVisibility ?? false)
        @include('components.internal-visibility')
    @endif
    @if($clip->lyrics_input && $audioAsset?->type !== 'bed_audio')
            <button type="button" class="sh-btn sh-btn--ghost" data-copy-lyrics>{{ __($clip->isNarration() ? 'ui.player.copy' : 'ui.song_studio.copy_lyrics') }}</button>
            <span role="status" data-lyrics-copied hidden>{{ __('ui.common.copied') }}</span>
    @endif
    @include('pages.studio.partials.remove')

            </div>
        </details>
    </header>
    @include('pages.studio.partials.rename')

    @include('pages.studio.partials.retention')
        <div class="song-studio-actions">
            @if($reelPending)
                <p role="status">{{ __('ui.studio.creating_reel') }} <a href="{{ route('progress.show', $reelJob) }}">{{ __('ui.progress.view') }}</a></p>
            @elseif($reelJob?->status === 'failed' && $reelJob->error_message === 'alignment_failed')
                <p role="alert">{{ __('ui.errors.error_alignment_failed') }}</p>
            @elseif(!$reel && $reelJob?->status === 'failed')
                <p class="sh-text-muted">{{ __('ui.errors.error_render_failed') }}</p>
            @endif
            @if($previewStudio)
                @include('pages.studio.partials.preview-list')
                @include('pages.studio.partials.earlier')
            @else
            <section aria-labelledby="studio-next-title"  data-credit-owner="{{ hash('sha256', auth()->id().'|'.$clip->id) }}">
                <h2 id="studio-next-title">{{ __($reel && !$reelPending ? 'reel_photo.done' : 'reel_photo.next') }}</h2>
                    @if(!$reelPending && $audioAsset)
                        <a href="#studio-reel-creation" class="sh-btn sh-btn--primary ws-make" data-open-reel aria-label="{{ $makeReelLabel }}">
                            @include('pages.studio.partials.icon', ['icon' => 'video']) {{ __('reel_photo.make') }}
                        </a>
                    @endif

            </section>
            <div class="studio-secondary-actions ws-options">
                <details>
                    <summary class="sh-btn sh-btn--ghost">{{ __('ui.common.download') }}</summary>

    @include('pages.studio.partials.downloads')
    @include('pages.studio.partials.caption')

                </details>
                <details id="ws-improve" @if(request()->isMethod('get') && session('line_error')) open @endif>
                    <summary class="sh-btn sh-btn--ghost">{{ __('workspace.improve') }}</summary>


    @include('pages.studio.partials.improvements')

                </details>
            </div>
            @endif
                @if(!$clip->isNarration() && $clip->status === 'ready' && $audioAsset?->type === 'song_audio')
                    @include('pages.studio.partials.another-song', ['song' => $clip, 'available' => $coverSpendable])
                @endif

        </div>
    @if($finishedReels->isNotEmpty())
        <h2>{{ __('workspace.reels') }}</h2>
        <div class="ws-grid">
            @foreach($finishedReels as $finished)
                @include('pages.studio.partials.reel-player',['inLibrary'=>false, 'reel'=>$finished, 'cover'=>$coverAsset, 'previous'=>!$finished->is_primary])
            @endforeach
        </div>
    @endif
</div>
<div class="song-studio-below">
