            <div class="studio-secondary-actions">
                @if($reelDownload)
                    <a href="{{ $reelDownload }}" class="sh-btn sh-btn--ghost" download data-download-reel>{{ __('workspace.mp4') }}</a>
                @endif
                @if($audioDownload)
                    <a href="{{ $audioDownload }}" class="sh-btn sh-btn--ghost" download>{{ $clip->isNarration() || $audioAsset->mime_type === 'audio/wav' ? __('ui.common.download') : __('ui.song_studio.download_song') }}</a>
                @endif
            </div>
            @include('pages.studio.partials.public-link')
            @if($reel && !$reelPending && $audioAsset)
                @unless($reelWatermarkPaid)
                    <div class="reel-invite">
                        {{ __('reel_photo.gentle') }}
                        <button type="button" class="sh-btn sh-btn--ghost" data-clean-download data-template="{{ $originalTemplate }}"
                            data-first="{{ $original['opening_line_1'] ?? '' }}" data-second="{{ $original['opening_line_2'] ?? '' }}">{{ __('offer.packs') }}</button>
                    </div>
                @endunless
            @endif
