<div class="sh-text-muted" style="white-space:normal;overflow-wrap:anywhere">
    @if(isset($choice['form']))
        {{ __('automatic.chose',['style'=>\App\Services\Pashto\Automatic::label($choice['chosen']),'mood'=>implode(' · ',array_map(fn($m)=>__('automatic.'.$m),$choice['moods']))]) }}
        <br>{{ __('automatic.about',['form'=>__('automatic.'.$choice['form']),'subject'=>__('automatic.'.$choice['subject'])]) }}
        @if(!empty($details))
            <br>{{ $choice['intensity'] }} · {{ $choice['character'] }}
            <br>1. {{ \App\Services\Pashto\Automatic::label($choice['best']) }}
            · 2. {{ \App\Services\Pashto\Automatic::label($choice['second']) }}
            <br>{{ __('automatic.'.$choice['reason']) }}
        @endif
    @else
        {{ __('automatic.fallback') }} · {{ \App\Services\Pashto\Automatic::label($choice['chosen']) }}
    @endif
</div>
