@extends('layouts.admin')
@section('title', 'File expiry preview — Shrang')
@section('content')
<div class="sh-page-wrap admin-page">
    <h1 class="sh-heading">{{ $today ? 'File expiry dry run' : 'File expiry preview' }}</h1>
    <p><a href="{{ route('admin.settings.index') }}">Back to Settings</a></p>
    @if($today && !$report['options']['enabled'])
        <p>File expiry is off. This is a preview using the planned activation date.</p>
    @endif
    <table class="sh-table">
        <thead><tr><th>Window</th><th>Clips</th><th>Media (GB)</th></tr></thead>
        <tbody>
            @foreach($report['bands'] as $days => $band)
                <tr><td>{{ $today ? 'Due through today (UTC)' : ($report['options']['activated_at'] ? 'Next ' : 'First ').$days.' days' }}</td><td>{{ $band['clips'] }}</td><td>{{ number_format($band['bytes'] / 1e9, 3) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @if($today)
        @foreach($report['today'] as $row)
            <p>{{ $row['clip']->display_title }} · {{ $row['clip']->id }} · {{ $row['files'] }} files · {{ number_format($row['bytes'] / 1e9, 3) }} GB</p>
        @endforeach
    @else
        <h2 class="sh-heading--sm">Exempt featured clips ({{ $report['exempt']->count() }})</h2>
        @forelse($report['exempt'] as $clip)
            <p>{{ $clip->display_title }} · {{ $clip->id }}</p>
        @empty
            <p>No clips currently qualify for the featuring exemption.</p>
        @endforelse
    @endif
</div>
@endsection
