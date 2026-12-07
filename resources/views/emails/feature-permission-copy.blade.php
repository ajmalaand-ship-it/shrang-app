<p>{{ __('pages.mail.feature_intro') }}</p>
@foreach($songs as $song)
    <p><strong>{{ $song['title'] }}</strong></p>
    @foreach(['keep' => __('pages.mail.feature_keep'), 'stop' => __('pages.mail.feature_stop')] as $action => $label)
        @if($song[$action])
            <a style="display:inline-block;padding:10px 14px;margin:0 6px 8px 0;background:#a64016;color:#fff;text-decoration:none;border-radius:5px;" href="{{ $song[$action] }}">{{ $label }}</a>
        @else
            <span>{{ $label }}</span>
        @endif
    @endforeach
@endforeach
<p>{{ __('pages.mail.feature_private') }}</p>
