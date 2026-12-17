@if($song->user_id === auth()->id())
    @php
        $available ??= app(\App\Services\CreditService::class)->spendableBalance(auth()->user());
        $settings = app(\App\Services\AdminSettingsService::class);
        $language = $song->language === 'fa' ? 'fa_af' : $song->language;
        $seconds = (int) ($songLength ?? $generationJob->request_metadata['requested_duration'] ?? 30);
        if (!in_array($seconds, [30,60,180], true) || ($seconds === 180 && !in_array($language, $settings->threeMinuteLanguages(), true))) {
            $seconds = 30;
        }
        $cost = $settings->songCreditCost($seconds);
        $points = fn ($n) => \App\Services\ArabicCount::points($n, 'ui.home.credits_word', true);
        $create = fn ($length) => \App\Services\InterfaceLinks::route('create', ['lang'=>$language, 'fresh'=>1, 'seconds'=>$length]);
        $canCreate = $available >= $cost;
        $destination = $canCreate ? $create($seconds) : \App\Services\InterfaceLinks::route('pricing');
    @endphp
    <div data-another-song data-available="{{ $available }}" @if($waiting ?? false) hidden @endif
         style="font-size:.875rem;line-height:1.45;padding:.65rem 0;border-block:1px solid var(--sh-border)">
        <p data-result-cost="{{ $cost }}" style="margin:0">
            {{ __('ui.credits.balance') }} · {{ $points($available) }} — {{ __('ui.song_studio.lengths.'.$seconds) }} · {{ $points($cost) }}
            @unless($canCreate)
                <strong style="display:block">{{ __('conversion.short', ['n'=>$points($cost - $available)]) }}</strong>
            @endunless
        </p>
        <div style="display:flex;align-items:center;flex-wrap:wrap;column-gap:1rem">
            @if($canCreate)
                <a style="color:var(--sh-orange);font-weight:600;padding-block:.6rem" href="{{ $destination }}">{{ __('studio_design.another_song') }}</a>
            @endif
            @foreach([30,60] as $shorter)
                @if($shorter < $seconds && ($price = $settings->songCreditCost($shorter)) < $cost && $price <= $available)
                    <a style="padding-block:.55rem;text-decoration:underline" href="{{ $create($shorter) }}">{{ __('ui.song_studio.lengths.'.$shorter) }} · {{ $points($price) }}</a>
                @endif
            @endforeach
            <a data-invite="result" target="_blank" rel="noopener" style="padding-block:.6rem;color:var({{ $canCreate ? '--sh-text-muted' : '--sh-orange' }})" href="{{ $canCreate ? route('credits',['from'=>'result']) : $destination }}">{{ __($canCreate ? 'conversion.buy' : 'studio_design.more_credits') }}</a>
        </div>
        @if($canCreate && $cost > 0)
            <span class="sh-text-muted" style="font-size:.8rem">{{ \App\Services\ArabicCount::choice('studio_design.songs_left', intdiv($available, $cost), ['credits'=>$points($available)]) }}</span>
        @endif
    </div>
@endif
