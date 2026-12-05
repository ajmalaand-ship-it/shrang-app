@extends("layouts.admin")
@section("title", "Audit Log — Admin")
@section("admin-content-class", "admin-content--table-list")
@section("content")
<div class="sh-page-wrap admin-page">
    <header class="sh-section">
        <h1 class="sh-heading">Audit Log</h1>
    </header>
    <div class="sh-card">
        <div class="sh-card__body">
            <table class="admin-page__table admin-audit-table">
                <thead>
                    <tr><th>Actor</th><th>Action</th><th>Target / Context</th><th>Change</th><th>IP</th><th>Time</th></tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->presentation['actor'] ?? $log->actor?->email ?? "system" }}</td>
                            <td>{{ $log->presentation['action'] ?? $log->action }}</td>
                            <td>{{ $log->presentation['target'] ?? '—' }}</td>
                            <td>
                                @forelse($log->presentation['changes'] ?? [] as $change)
                                    @if(is_array($change))
                                        <div>{{ $change['label'] }}: <bdi>{{ $change['before'] }}</bdi> → <bdi>{{ $change['after'] }}</bdi></div>
                                    @else
                                        <div dir="auto">{{ $change }}</div>
                                    @endif
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td>{{ $log->ip_address }}</td>
                            <td>{{ $log->created_at->format("Y-m-d H:i:s") }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:1rem;">{{ $logs->links() }}</div>
        </div>
    </div>
</div>
@endsection
