@php($beds = $pricing['credit_cost_bed']>0?intdiv($pricing['free_tier_bonus'],$pricing['credit_cost_bed']):__('ui.pricing_live.free'))
@php($songs = $pricing['credit_cost_song_60']>0?intdiv($pricing['free_tier_bonus'],$pricing['credit_cost_song_60']):__('ui.pricing_live.free'))
<div class="sh-card" style="margin-bottom:2rem;border-color:rgba(232,115,42,0.3);">
<div class="sh-card__header" style="color:var(--sh-orange);">{{ __('pages.pricing.free_to_start') }}</div>
<div class="sh-card__body">
<p class="sh-text-muted" style="margin-bottom:1rem;">{{ \App\Services\ArabicCount::label('pages.pricing.free_intro', ['bonus'=>$pricing['free_tier_bonus']]) }} @if(app(\App\Services\EmailVerificationPolicy::class)->enabled()){{ __('ui.product.confirm_for_credits') }}@endif</p>
<ul style="list-style:none;display:flex;flex-direction:column;gap:0.5rem;">
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ \App\Services\ArabicCount::label($songs === 1 ? 'pages.pricing.free_song' : 'pages.pricing.free_songs', ['songs'=>$songs,'credits'=>$pricing['credit_cost_song_60']]) }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ \App\Services\ArabicCount::label($beds === 1 ? 'pages.pricing.free_bed' : 'pages.pricing.free_beds', ['beds'=>$beds,'credits'=>$pricing['credit_cost_bed']]) }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing_live.included') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('pages.pricing.free_studio') }}</span></li>
</ul>
</div></div>
