@php
    $beds = $pricing['credit_cost_bed']>0?intdiv($pricing['free_tier_bonus'],$pricing['credit_cost_bed']):__('ui.pricing_live.free');
@endphp
<div class="sh-card" style="margin-bottom:2rem;border-color:rgba(232,115,42,0.3);">
<div class="sh-card__header" style="color:var(--sh-orange);">{{ __('pages.pricing.free_to_start') }}</div>
<div class="sh-card__body">
<p class="sh-text-muted" style="margin-bottom:1rem;">{{ \App\Services\ArabicCount::label('pages.pricing.free_intro', ['bonus'=>$pricing['free_tier_bonus']]) }} @if(app(\App\Services\EmailVerificationPolicy::class)->enabled()){{ __('ui.product.confirm_for_credits') }}@endif</p>
@php
    $bonus = $pricing['free_tier_bonus'];
    $one = $pricing['credit_cost_song_60'];
    $pair = $one + $pricing['credit_cost_song_30'];
    $long = $pricing['credit_cost_song_180'];
    $bed = $pricing['credit_cost_bed'];
    $song = __('ui.media_display.song');
    $rows = [];
    if ($one <= $bonus) $rows[] = [$song.' · '.__('ui.song_studio.lengths.60'), $one];
    if ($pair <= $bonus) $rows[] = [$song.' · '.__('ui.song_studio.lengths.30').' + '.$song.' · '.__('ui.song_studio.lengths.60'), $pair];
    if ($long <= $bonus && app(\App\Services\AdminSettingsService::class)->threeMinuteLanguages()) $rows[] = [$song.' · '.__('ui.song_studio.lengths.180'), $long];
    if ($bed <= $bonus) $rows[] = [__('ui.product.background_music').' × '.\App\Services\InterfaceFormat::number($bed ? $beds : 1), $bed ? $beds*$bed : 0];
@endphp
@if($rows)
<style>
    .free-examples { width:100%; border-collapse:collapse; font-size:.9rem; text-align:start; }
    .free-examples thead th { overflow-wrap:normal; word-break:keep-all; hyphens:none; }
    .free-examples thead th:not(:first-child) { white-space:nowrap; width:1%; }
    @media(max-width:480px) {
        .free-examples thead th { font-size:.8rem; padding-inline:.2rem; }
        .free-examples tbody th { overflow-wrap:normal; }
    }
</style>
<table class="free-examples">
    <caption style="text-align:start;padding-bottom:.4rem">{{ __('conversion.examples') }}</caption>
    <thead><tr>
        <th style="text-align:start">{{ __('conversion.example') }}</th>
        <th style="text-align:center;padding-inline:.25rem">{{ __('ui.studio_text_labels.cost') }}</th>
        <th style="text-align:center;padding-inline:.25rem">{{ __('conversion.remaining') }}</th>
    </tr></thead>
    <tbody>
    @foreach($rows as [$example,$amount])
        <tr style="border-top:1px solid var(--sh-border)">
            <th scope="row" style="padding-block:.42rem;font-weight:400;text-align:start">{{ $example }}</th>
            <td style="text-align:center;padding-inline:.35rem">{{ \App\Services\InterfaceFormat::number($amount) }}</td>
            <td style="text-align:center;color:var(--sh-orange)">{{ \App\Services\InterfaceFormat::number($bonus-$amount) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="sh-text-muted" style="margin:.45rem 0;font-size:.84rem">{{ __('conversion.eligibility') }}</p>
@endif
<ul style="list-style:none;padding:0">
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('ui.pricing_live.included') }}</span></li>
<li style="display:flex;gap:0.75rem;"><span style="color:var(--sh-orange);">✓</span><span class="sh-text-muted">{{ __('pages.pricing.free_studio') }}</span></li>
</ul>
</div></div>
