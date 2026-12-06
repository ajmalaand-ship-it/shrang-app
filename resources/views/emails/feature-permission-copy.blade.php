<p>{{ __('copy.feature_intro') }}</p>
@foreach($songs as $song)
    <p><strong>{{ $song['title'] }}</strong></p>
    @foreach(['keep' => __('copy.feature_keep'), 'stop' => __('copy.feature_stop')] as $action => $label)
        @if($song[$action])
            <a style="display:inline-block;padding:10px 14px;margin:0 6px 8px 0;background:#a64016;color:#fff;text-decoration:none;border-radius:5px;" href="{{ $song[$action] }}">{{ $label }}</a>
        @else
            <span>{{ $label }}</span>
        @endif
    @endforeach
@endforeach
<p>{{ __('copy.feature_private') }}</p>
