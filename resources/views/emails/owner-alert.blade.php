<!doctype html>
<html lang="en"><body>
<h1>Shrang needs attention</h1>
<p>When: {{ $occurredAt }}</p>
@foreach ($sections as $section)
<p><strong>{{ $section['label'] }}</strong>: {{ $section['summary'] }}</p>
@if ($section['lines'] !== [])
<ul>
@foreach ($section['lines'] as $line)
<li>{{ $line }}</li>
@endforeach
</ul>
@endif
@endforeach
<p>Check <a href="{{ $adminUrl }}">Shrang Admin</a>. Generation problems are listed under Jobs and AI Usage. Backup and server problems are recorded in the existing server logs.</p>
</body></html>
