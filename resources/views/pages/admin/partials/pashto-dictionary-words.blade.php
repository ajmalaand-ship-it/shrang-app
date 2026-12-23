<p>Dictionary words used</p>
@if($entries)
    <ul>
        @foreach($entries as $entry)
            <li><bdi lang="ps" dir="rtl">{{ $entry['typed_word'] ?? $entry['word'] }} → {{ $entry['marked'] }}@if(!empty($entry['sing_as'])) → {{ $entry['sing_as'] }}@endif</bdi> · {{ ucfirst($entry['source']) }}</li>
        @endforeach
    </ul>
@else
    <p>None</p>
@endif
