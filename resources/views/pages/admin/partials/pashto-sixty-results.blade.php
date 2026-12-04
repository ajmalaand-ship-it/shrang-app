<h4>Results</h4>
<table style="width:100%;text-align:start">
    <thead><tr><th scope="col">Song</th><th scope="col">Version</th><th scope="col">Rating</th></tr></thead>
    <tbody>
        @foreach($result['rows'] as $number => $row)
            <tr><th scope="row">{{ $number }}</th><td>{{ $row['version'] }}</td><td>{{ $row['rating'] }}</td></tr>
        @endforeach
    </tbody>
</table>
<ul>
    @foreach($result['totals'] as $version => $score)
        <li>{{ $version }} · {{ $score }} / 4</li>
    @endforeach
</ul>
<p><strong>{{ count($result['winners']) === 1 ? 'Winner' : 'Tied' }}</strong> — {{ implode(', ', $result['winners']) }}</p>
