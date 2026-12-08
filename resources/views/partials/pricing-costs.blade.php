@foreach(['credit_cost_song_30','credit_cost_song_60','credit_cost_song_180','credit_cost_bed','credit_cost_cover_new','credit_cost_reel'] as $priceKey)
<div class="studio-details__row"><span>{{ __('ui.pricing_labels.'.$priceKey) }}</span><span>{{ $pricing[$priceKey] === 0 ? __('ui.pricing_live.free') : \App\Services\ArabicCount::label('ui.pricing_live.credits', ['credits'=>$pricing[$priceKey]]) }}</span></div>
@endforeach
<p class="sh-text-muted">{{ __('ui.pricing_live.included') }} · {{ \App\Services\ArabicCount::label('ui.pricing_live.daily', ['limit'=>$pricing['reel_daily_limit']]) }}</p>

<p class="sh-text-muted">{{ \App\Services\ArabicCount::label('pages.pricing.signup_offer', ['bonus'=>$pricing['free_tier_bonus']]) }}</p>
