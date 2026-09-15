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
            <a class="sh-btn sh-btn--ghost" href="{{ $posthogUrl }}" target="_blank" rel="noopener noreferrer">Open PostHog</a>
        </form>
        <p>PostHog holds the detailed reports, session replay and heatmaps.</p>
    </div></section>
    @if($analytics === null)
        <div class="sh-card"><div class="sh-card__body" role="status">Analytics is temporarily unavailable.</div></div>
    @else
        @if($analytics['refresh_delayed'] ?? false)
            <p role="status">Showing the latest available analytics data. Live refresh is temporarily delayed.</p>
        @endif
        <p>Last updated: {{ $analytics['refreshed_at'] }}</p>
        <p>Last {{ $days }} days ending {{ $analytics['as_of'] }}. Previous = the preceding {{ $days }} days. Analytics refreshes in the background about every five minutes.</p>
        @php
            $event = fn($name,$period='current',$index=0) => $analytics['events'][$period][$name][$index] ?? 0;
            $cards = [
                'Active users / visitors'=>[$analytics['audience']['current'][0],$analytics['audience']['previous'][0]],
                'New accounts'=>[$event('account_created'),$event('account_created','previous')],
                'Successful Songs'=>[$event('song_generation_succeeded'),$event('song_generation_succeeded','previous')],
                'Failed Songs'=>[$event('song_generation_failed'),$event('song_generation_failed','previous')],
                'Generation success rate'=>[$analytics['rate']['current'],$analytics['rate']['previous']],
                'Credit purchases'=>[$event('credit_purchase_completed'),$event('credit_purchase_completed','previous')],
                'Purchase amount (USD)'=>[$analytics['money']['current'],$analytics['money']['previous']],
                'Credits purchased'=>[$event('credit_purchase_completed','current',2),$event('credit_purchase_completed','previous',2)],
            ];
        @endphp
        <div class="admin-stats">
        @foreach($cards as $label => [$current,$previous])
            <div class="sh-card admin-stat"><div class="sh-card__body"><div class="admin-stat__label">{{ $label }}</div><div class="admin-stat__number">{{ is_int($current) ? number_format($current) : $current }}</div><small>Previous: {{ is_int($previous) ? number_format($previous) : $previous }}</small></div></div>
        @endforeach
        </div>
        <p>Active users include anonymous visitors and identified users seen in pageviews or product outcomes. Success rate = successful ÷ completed generations across Song, Bed, Cover and Reel; in-progress work is excluded. Purchases are gross completed purchases, before refunds. Analytics can be delayed or incomplete and is not the financial ledger.</p>
        <section class="sh-card sh-section"><div class="sh-card__header">Creation activity</div><div class="sh-card__body"><div class="analytics-table-scroll" role="region" aria-label="Creation activity table" tabindex="0"><table class="sh-table"><thead><tr><th>Type</th><th>Started</th><th>Succeeded</th><th>Failed</th></tr></thead><tbody>
        @foreach(['song'=>'Song','bed'=>'Bed Music','cover'=>'Cover','reel'=>'Reel'] as $type=>$label)
            <tr><th>{{ $label }}</th><td>{{ in_array($type,['song','bed']) ? number_format($event($type.'_generation_started')) : '—' }}</td><td>{{ number_format($event($type.'_generation_succeeded')) }}</td><td>{{ number_format($event($type.'_generation_failed')) }}</td></tr>
        @endforeach
        </tbody></table></div><p>Counts use server-confirmed outcomes. Cover/Reel started events are not tracked.</p></div></section>
        <section class="sh-card sh-section"><div class="sh-card__header">People and product</div><div class="sh-card__body">
            <p>Public clips published: <strong>{{ number_format($event('clip_published_public')) }}</strong></p>
            <h3>Generation languages</h3><p>Successful Song and Bed generations.</p>
            <ul>@forelse($analytics['languages'] as $language=>$total)<li>{{ ['ps'=>'Pashto','fa'=>'Farsi','prs'=>'Dari','ur'=>'Urdu','ar'=>'Arabic','hi'=>'Hindi','en'=>'English','other'=>'Other / unknown'][$language] }}: {{ number_format($total) }}</li>@empty<li>No activity in this period.</li>@endforelse</ul>
            <h3>Platform usage</h3><p>Active users per platform; someone using multiple platforms can appear in each.</p>
            <ul>@foreach($analytics['platforms'] as $platform=>$total)<li>{{ $platform }}: {{ number_format($total) }}</li>@endforeach</ul>
        </div></section>
        <section class="sh-card sh-section"><div class="sh-card__header">New-account funnel</div><div class="sh-card__body">
            <ol><li>Account created: {{ number_format($analytics['funnel']['account']) }}</li><li>First successful Song after signup: {{ number_format($analytics['funnel']['song']) }}</li><li>Credit purchase after that Song: {{ number_format($analytics['funnel']['purchase']) }}</li></ol>
            <p>Unique users, in order. Signup and every following step must occur within the selected period. Recent signups have had less time to complete the funnel.</p>
        </div></section>
        <section class="sh-card sh-section"><div class="sh-card__header">Web traffic</div><div class="sh-card__body">
            <p>Pageviews: {{ number_format($analytics['audience']['current'][2]) }} · Visitors: {{ number_format($analytics['audience']['current'][1]) }}</p>
            <h3>Top page groups</h3><ul>@forelse($analytics['pages'] as $page=>$total)<li>{{ $page }}: {{ number_format($total) }}</li>@empty<li>No pageviews in this period.</li>@endforelse</ul>
        </div></section>
    @endif
</div>
@endsection
