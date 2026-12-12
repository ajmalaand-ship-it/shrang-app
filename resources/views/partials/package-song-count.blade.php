@php($songCount = app(\App\Services\PricingService::class)->packageSongs((int)$packageCredits))
<p class="sh-text-muted" style="{{ ($prominent ?? false) ? 'font-size:1.45rem;font-weight:700;color:var(--sh-orange);margin-block:.25rem;' : 'font-size:.85rem' }}">{{ $songCount === null ? __('ui.pricing_live.songs_free') : \App\Services\ArabicCount::label('ui.pricing_live.package_songs', ['songs'=>$songCount]) }}</p>
<p class="sh-text-muted" style="font-size:.75rem">{{ __('pages.pricing.song_definition') }}</p>
