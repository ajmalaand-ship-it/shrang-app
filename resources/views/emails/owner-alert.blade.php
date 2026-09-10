<!doctype html>
<html lang="en"><body>
<h1>Shrang needs attention</h1>
<p>When: {{ $occurredAt }}</p>
@foreach ($issues as $area => $reason)
<p><strong>{{ ucfirst($area) }}</strong>: {{ $reason }}</p>
@endforeach
<p>Check <a href="{{ $adminUrl }}">Shrang Admin</a>. Generation problems are listed under Jobs and AI Usage. Backup and server problems are recorded in the existing server logs.</p>
</body></html>
