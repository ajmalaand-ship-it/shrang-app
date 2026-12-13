<style>
.dashboard-brief h3{margin:0 0 12px;font-size:1rem}
.dashboard-brief a{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 14px;color:var(--sh-orange-light);text-decoration:none;background:#ff812410;border:1px solid #b5642e66;border-radius:12px;margin-bottom:8px;overflow-wrap:anywhere}
.dashboard-brief a:hover{border-color:var(--sh-orange)}
.dashboard-brief a span{color:var(--sh-text);font-size:.875rem}
.dashboard-brief table{width:100%;border-collapse:collapse;margin:18px 0 12px;font-variant-numeric:tabular-nums;table-layout:fixed}
.dashboard-brief th,.dashboard-brief td{padding:14px 8px;border-bottom:1px solid var(--sh-border);text-align:right;overflow-wrap:anywhere}
.dashboard-brief th:first-child{width:40%;text-align:left;padding-left:0}
.dashboard-brief th{font-weight:500}
.dashboard-brief td{font-size:1.1rem;font-weight:600}
.dashboard-brief thead,.dashboard-brief small{font-size:.875rem;color:var(--sh-text-muted)}
@media(max-width:640px){
    .dashboard-brief a{align-items:start;flex-direction:column;gap:4px}
    .dashboard-brief th,.dashboard-brief td{font-size:.84rem;padding:12px 3px}
    .dashboard-brief th:first-child{width:34%}
}
</style>
<div class="dashboard-brief">
    <h3>{{ __('admin_reports.attention') }}</h3>
    @forelse($alerts as [$label, $url, $detail])
        <a href="{{ $url }}">{{ __('admin_reports.'.$label) }}
            @if($detail !== null)<span>{{ $detail }}</span>@endif
        </a>
    @empty
        <p class="sh-text-muted">{{ __('admin_reports.clear') }}</p>
    @endforelse
    <table aria-label="{{ __('admin_reports.summary') }}">
        <thead><tr>
            @foreach(['metric', 'today', 'week'] as $header)
                <th scope="col">{{ __('admin_reports.'.$header) }}</th>
            @endforeach
        </tr></thead>
        <tbody>
        @foreach(['accounts','successful_songs','success_rate','purchases','amount'] as $key)
            <tr>
                <th scope="row">{{ __('admin_reports.'.$key) }}</th>
                @foreach([$today[$key], $week[$key]] as $number)
                    <td>{{ is_int($number) ? number_format($number) : $number }}</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    <small>{{ __('admin_reports.utc') }} {{ __('admin_analytics.summary_note') }}</small>
</div>
