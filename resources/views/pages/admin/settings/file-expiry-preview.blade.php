@extends('layouts.admin')
@section('title', 'File expiry preview — Shrang')
@section('content')
<div class="sh-page-wrap admin-page">
    <h1 class="sh-heading">{{ $today ? 'File expiry dry run' : 'File expiry preview' }}</h1>
    <p><a href="{{ route('admin.settings.index') }}">Back to Settings</a></p>
    @if($today && !$report['options']['enabled'])
        <p>File expiry is off. This preview shows files due now.</p>
    @endif
    <table class="sh-table">
        <thead><tr><th>Window</th><th>Clips</th><th>Media (GB)</th></tr></thead>
        <tbody>
            @foreach($report['bands'] as $days => $band)
                <tr><td>{{ $today ? 'Due now' : ($report['options']['activated_at'] ? 'Next ' : 'First ').$days.' days' }}</td><td>{{ $band['clips'] }}</td><td>{{ number_format($band['bytes'] / 1e9, 3) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @if($today)
        @foreach($report['today'] as $row)
            <p>{{ $row['clip']->display_title }} · {{ $row['clip']->id }} · {{ $row['files'] }} files · {{ number_format($row['bytes'] / 1e9, 3) }} GB</p>
        @endforeach
    @endif
</div>
@endsection
