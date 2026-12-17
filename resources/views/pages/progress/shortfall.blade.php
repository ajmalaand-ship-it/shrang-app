<div data-recovery-shortfall @if(empty($offer['short'])) hidden @endif style="margin-block:.65rem;line-height:1.6;text-wrap:balance">
    <p data-recovery-price>{{ $offer['price'] ?? '' }}</p>
    <strong data-recovery-gap>{{ $offer['short'] ?? '' }}</strong>
    <div style="display:flex;flex-wrap:wrap;gap:.75rem;justify-content:center;align-items:center;margin-top:.4rem">
        <a data-recovery-lengths href="{{ route('progress.edit', ['generationJob'=>$jobId, 'mode'=>'duration']) }}"
           @if(empty($offer['alternatives'])) hidden @endif style="text-decoration:underline">{{ $offer['alternatives'] ?? '' }}</a>
        <a data-recovery-buy target="_blank" rel="noopener" href="{{ \App\Services\InterfaceLinks::route('pricing') }}"
           style="color:var(--sh-orange);font-weight:600">{{ __('conversion.buy') }}</a>
    </div>
</div>
