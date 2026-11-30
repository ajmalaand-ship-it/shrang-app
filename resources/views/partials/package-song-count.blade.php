@php($songCount = app(\App\Services\PricingService::class)->packageSongs((int)$packageCredits))
<p class="sh-text-muted" style="font-size:.85rem">{{ $songCount === null ? __('ui.pricing_live.songs_free') : __('ui.pricing_live.package_songs',['songs'=>$songCount]) }}</p>
<p class="sh-text-muted" style="font-size:.75rem">{{ __('ui.pricing_live.song_definition') }}</p>
