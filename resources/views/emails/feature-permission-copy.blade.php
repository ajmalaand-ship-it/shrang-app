<p>Thanks for making music with Shrang. May we keep featuring these songs?</p>
@foreach($songs as $song)
    <p><strong>{{ $song['title'] }}</strong></p>
    @foreach(['keep' => 'Keep featuring', 'stop' => 'Stop featuring'] as $action => $label)
        @if($song[$action])
            <a style="display:inline-block;padding:10px 14px;margin:0 6px 8px 0;background:#a64016;color:#fff;text-decoration:none;border-radius:5px;" href="{{ $song[$action] }}">{{ $label }}</a>
        @else
            <span>{{ $label }}</span>
        @endif
    @endforeach
@endforeach
<p>Choose “Stop featuring” to make a song private.</p>
<p>The Shrang team</p>
