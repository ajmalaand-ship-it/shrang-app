@extends('layouts.admin')
@section('title', 'Analytics')
@section('admin-content-class', 'analytics-content')
@section('content')
<style>
.analytics-content { min-width: 0; }
.analytics-page { padding-block: 1rem 2rem; line-height: 1.6; }
.analytics-page .sh-card__body { padding: 1.25rem; min-width: 0; }
.analytics-page .sh-card__header { padding: 1rem 1.25rem; }
.analytics-page p { margin-block: 0 1rem; }
.analytics-page h3 { margin-block: 1.5rem .5rem; }
.analytics-page ul, .analytics-page ol { padding-inline-start: 1.5rem; margin-block: .75rem 1.25rem; }
.analytics-page li { padding-inline-start: .25rem; overflow-wrap: anywhere; }
.analytics-page li + li { margin-top: .6rem; }
.analytics-page .sh-card__body > :last-child { margin-bottom: 0; }
.analytics-page form { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.analytics-page form .sh-input { width: auto; max-width: 100%; }
.analytics-page .admin-stats { grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); grid-auto-rows: 1fr; gap: 1rem; }
.analytics-page .admin-stat .sh-card__body { display: flex; flex-direction: column; height: 100%; gap: .75rem; }
.analytics-page .admin-stat__label { margin: 0; min-height: 2.8em; line-height: 1.4; }
.analytics-page .admin-stat__number { line-height: 1.25; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
.analytics-page .admin-stat small { display: block; margin-top: auto; padding-top: .25rem; line-height: 1.5; }
.analytics-table-scroll { max-width: 100%; overflow-x: auto; margin-bottom: 1rem; }
.analytics-page .sh-table { width: 100%; min-width: 440px; border-collapse: collapse; }
.analytics-page .sh-table th, .analytics-page .sh-table td { padding: .875rem 1rem; text-align: right; white-space: nowrap; line-height: 1.5; font-variant-numeric: tabular-nums; }
.analytics-page .sh-table th:first-child { text-align: left; }
@media (max-width: 640px) {
    .analytics-content { padding: 1rem; }
    .analytics-page { padding-inline: 0; }
    .analytics-page .sh-card__body, .analytics-page .sh-card__header { padding: 1rem; }
}
</style>
<div class="sh-page-wrap analytics-page">
    <section class="sh-card sh-section"><div class="sh-card__body">
        <form method="GET" action="{{ route('admin.analytics.index') }}">
            <label for="analytics-days">Period</label>
            <select name="days" id="analytics-days" class="sh-input"><option value="7" @selected($days === 7)>Last 7 days</option><option value="30" @selected($days === 30)>Last 30 days</option></select>
            <button class="sh-btn sh-btn--primary" type="submit">Apply</button>
        </form>
    </div></section>
    <p>{{ __('admin_analytics.database_period', ['days' => $days, 'end' => $totalsEnd]) }}</p>
    @php
        $cards = [];
        if ($analytics !== null) {
            foreach (['visitors', 'sessions'] as $metric) {
                $cards[__('admin_analytics.'.$metric)] = [$analytics['current'][$metric], $analytics['previous'][$metric]];
            }
        }
        foreach (['accounts', 'successful_songs', 'failed_songs', 'success_rate', 'purchases', 'amount', 'credits'] as $metric) {
            $cards[__('admin_analytics.'.$metric)] = [$totals['current'][$metric], $totals['previous'][$metric]];
        }
    @endphp
    <div class="admin-stats">
    @foreach($cards as $label => [$current,$previous])
        <div class="sh-card admin-stat"><div class="sh-card__body"><div class="admin-stat__label">{{ $label }}</div><div class="admin-stat__number">{{ is_int($current) ? number_format($current) : $current }}</div><small>Previous: {{ is_int($previous) ? number_format($previous) : $previous }}</small></div></div>
    @endforeach
    </div>
    <p>{{ __('admin_analytics.summary_note') }}</p>
    @if($analytics === null)
        <div class="sh-card"><div class="sh-card__body" role="status">{{ __('admin_analytics.collecting') }}</div></div>
    @else
        <section class="sh-card sh-section">
            <div class="sh-card__header">{{ __('admin_analytics.google') }}</div>
            <div class="sh-card__body">
                <p>{{ __('admin_analytics.google_period', ['days' => $days]) }}</p>
                @foreach (['countries', 'sources', 'landing_pages'] as $report)
                    <h3>{{ __('admin_analytics.'.$report) }}</h3>
                    <ol>
                        @forelse ($analytics[$report] as [$label, $sessions])
                            <li>{{ $label }} · {{ number_format($sessions) }}</li>
                        @empty
                            <li>{{ __('admin_analytics.collecting') }}</li>
                        @endforelse
                    </ol>
                @endforeach
            </div>
        </section>
    @endif
    <section class="sh-card sh-section">
        <div class="sh-card__header">{{ __('admin_analytics.ads_results') }}</div>
        <div class="sh-card__body">
            <p>{{ __('admin_analytics.ads_note') }}</p>
            @if ($campaigns === [])
                <p>{{ __('admin_analytics.no_campaigns') }}</p>
            @else
                <div class="analytics-table-scroll" role="region" aria-label="{{ __('admin_analytics.ads_results') }}" tabindex="0">
                    <table class="sh-table">
                        <thead><tr>
                            @foreach (['campaign', 'signups', 'purchases', 'revenue'] as $column)
                                <th scope="col">{{ __('admin_analytics.'.$column) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach ($campaigns as $campaign)
                            <tr>
                                <th scope="row">{{ $campaign['campaign'] }}</th>
                                <td>{{ number_format($campaign['signups']) }}</td>
                                <td>{{ number_format($campaign['purchases']) }}</td>
                                <td>{{ number_format($campaign['cents'] / 100, 2) }} USD</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
