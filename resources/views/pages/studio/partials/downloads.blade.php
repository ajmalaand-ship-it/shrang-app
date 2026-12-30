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
                <details data-download-part>
                    <summary class="sh-btn sh-btn--ghost">{{ __('changes.excerpt') }}</summary>
                    <form method="get" action="{{ $audioAsset->delivery_url }}" style="display:grid;gap:10px;padding-block:10px">
                        <input type="hidden" name="download" value="1">
                        <label>{{ __('changes.from_second') }}
                            <input type="number" class="sh-input" name="part_start" required value="0" min="0" max="{{ $audioAsset->duration_seconds-1 }}" oninput="this.form.part_end.min=Number(this.value)+1">
                        </label>
                        <label>{{ __('changes.to_second') }}
                            <input type="number" class="sh-input" name="part_end" required value="{{ min(30,$audioAsset->duration_seconds) }}" min="1" max="{{ $audioAsset->duration_seconds }}">
                        </label>
                        <button class="sh-btn sh-btn--primary">{{ __('ui.common.download') }} · MP3</button>
                    </form>
                </details>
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
