    @if($audioAsset?->type === 'song_audio')
        @php
            $tagLanguage = [
                'ps' => 'Pashto', 'fa' => 'Dari', 'fa_af' => 'Dari', 'fa_ir' => 'Farsi',
                'ur' => 'Urdu', 'ar' => 'Arabic', 'hi' => 'Hindi', 'en' => 'English',
                'es' => 'Spanish', 'pt' => 'Portuguese', 'fr' => 'French', 'de' => 'German',
                'ja' => 'Japanese', 'ko' => 'Korean',
            ][$clip->language] ?? null;
        @endphp
        <section class="studio-post-section" aria-labelledby="studio-post-heading">
            <h2 id="studio-post-heading">{{ __('studio_design.ready_to_post') }}</h2>
            <div class="sh-card studio-caption-card"><div class="sh-card__body">
                <div data-studio-caption data-ph-sensitive>
                    <p class="studio-caption-title sh-song-text" lang="{{ str_replace('_', '-', $clip->language) }}" dir="auto">{{ $displayTitle }}</p>
                    <p>{{ $clip->isNarration() ? __('narration.name').' · shrang.com' : __('studio_design.caption') }}</p>
                    <p class="studio-caption-tags" dir="ltr">#{{ in_array(app()->getLocale(), ['fa', 'fa-ir'], true) ? __('ui.home.brand') : 'Shrang' }}{{ $clip->isNarration() ? ' #Narration' : ($tagLanguage ? ' #'.$tagLanguage.'Music' : ' #Music') }}</p>
                </div>
                <div class="studio-caption-actions">
                    @if($reel)
                        <ul class="studio-detail-labels">
                            <li>{{ __('studio_design.vertical') }}</li>
                            <li>{{ __('studio_design.fits') }}</li>
                        </ul>
                    @endif
                    <button class="sh-btn sh-btn--ghost" type="button" data-copy-caption data-copied-label="{{ __('ui.player_javascript.copied') }}">{{ __('studio_design.copy_caption') }}</button>
                    <span class="studio-caption-status" role="status" data-caption-status></span>
                </div>
            </div></div>
        </section>
    @endif
