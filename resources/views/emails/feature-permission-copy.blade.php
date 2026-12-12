<p>{{ __('pages.mail.feature_intro') }}</p>
@foreach($songs as $song)
    <p><strong>{{ $song['title'] }}</strong></p>
    @foreach(['keep' => __('pages.mail.feature_keep'), 'stop' => __('pages.mail.feature_stop')] as $action => $label)
        @if($song[$action] || ($isSample ?? false))
            @include('emails.action', ['actionUrl' => $song[$action], 'actionText' => $label])
        @else
            <span>{{ $label }}</span>
        @endif
    @endforeach
@endforeach
<p>{{ __('pages.mail.feature_private') }}</p>
