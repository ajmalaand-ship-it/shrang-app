@php($songCount = app(\App\Services\PricingService::class)->packageSongs((int)$packageCredits))
<p class="sh-text-muted" style="{{ ($creditCard ?? false) ? 'font-size:.9rem;margin-block:.4rem 1rem;' : 'font-size:.85rem' }}">{{ $songCount === null ? __('ui.pricing_live.songs_free') : \App\Services\ArabicCount::label('ui.pricing_live.package_songs', ['songs'=>$songCount]) }}</p>
@unless($creditCard ?? false)
<p class="sh-text-muted" style="font-size:.75rem">{{ __('pages.pricing.song_definition') }}</p>
@endunless
