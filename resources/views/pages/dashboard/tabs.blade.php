<nav class="ws-tabs">
    @foreach(['songs','reels'] as $tab)
        <a @if($tab===$active) aria-current="page" @endif href="{{ \App\Services\InterfaceLinks::route('dashboard',$tab==='songs'?[]:['tab'=>'reels']) }}">{{ __('workspace.'.$tab) }}</a>
    @endforeach
</nav>
