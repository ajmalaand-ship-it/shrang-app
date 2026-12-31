            <div class="studio-secondary-actions">
                @if($reelDownload)
                    <a href="{{ $reelDownload }}" class="sh-btn sh-btn--ghost" download data-download-reel>{{ __('workspace.mp4') }}</a>
                @endif
                @if($audioDownload)
                    <a href="{{ $audioDownload }}" class="sh-btn sh-btn--ghost" download>{{ $clip->isNarration() || $audioAsset->mime_type === 'audio/wav' ? __('ui.common.download') : __('ui.song_studio.download_song') }}</a>
                @endif
            </div>
            @if($audioDownload && ($previewStudio??false))
                @include('pages.studio.partials.excerpt',['player'=>'studioAudio','excerptTools'=>$tools])
            @elseif($audioDownload && auth()->user()?->isAdmin() && $clip->user_id === auth()->id()
                && $audioAsset->type === 'song_audio' && $audioAsset->mime_type === 'audio/mpeg'
                && $audioAsset->duration_seconds > 0 && $audioAsset->duration_seconds <= 305)
                @include('pages.studio.partials.excerpt',['player'=>'studioAudio','excerptTools'=>[]])
                <script src="{{ asset('js/studio-preview.js') }}?v={{ filemtime(public_path('js/studio-preview.js')) }}" defer></script>
            @endif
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
