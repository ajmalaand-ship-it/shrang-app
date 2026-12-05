<p>Dictionary words used</p>
@if($entries)
    <ul>
        @foreach($entries as $entry)
            <li><bdi lang="ps" dir="rtl">{{ $entry['word'] }} → {{ $entry['marked'] }}</bdi> · {{ ucfirst($entry['source']) }}</li>
        @endforeach
    </ul>
@else
    <p>None</p>
@endif
