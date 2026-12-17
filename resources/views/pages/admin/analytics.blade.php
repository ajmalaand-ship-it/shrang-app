@extends('layouts.admin')
@section('title', 'Analytics')
@section('admin-content-class', 'analytics-content')
@section('content')
<style>
.analytics-content { min-width: 0; }
.analytics-page { padding-block: 0; line-height: 1.6; }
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
.ga-grid, .ga-split, .ga-overview { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
.ga-grid > .sh-card:only-child, .ga-card-wide { grid-column: 1 / -1; }
.ga-grid .sh-card { min-width: 0; }
.ga-grid h3 { margin: 0; font-size: 1rem; }
.ga-grid h4 { margin: 0 0 .5rem; }
.ga-muted { color: var(--sh-text-muted); }
.ga-overview, .ga-devices, .ga-grid dd { margin: 0; }
.ga-devices div { display: grid; grid-template-columns: 1fr auto; gap: .25rem .5rem; }
.ga-devices meter { grid-column: 1 / -1; width: 100%; margin: 0 0 .5rem; accent-color: var(--sh-orange); }
#by-language .language-table { font-size: .875rem; }
#by-language .language-table :is(th,td) { padding: .6rem .45rem; }
#by-language .language-table thead th { white-space: normal; vertical-align: bottom; }
#by-language .language-table tbody th { white-space: normal; min-width: 6.5rem; max-width: 9rem; }
#by-language tbody tr + tr { border-top: 1px solid var(--sh-border); }
#by-language .language-best { background: #1d4035; color: #a2f2cd; font-weight: 700; }
.analytics-page .language-table th[scope=row] { position: sticky; left: 0; background: var(--sh-surface, #211d1b); }
.analytics-page .language-table small { margin-inline-start: .4rem; opacity: .75; }
.analytics-page .search-connection { overflow-wrap: anywhere; }
.analytics-page .ga-ranking { margin: 0; }
.ga-ranking li span { display: inline-block; max-width: 75%; }
.ga-ranking strong { float: right; font-variant-numeric: tabular-nums; }
.analytics-page .ga-bars { list-style: none; display: flex; gap: .35rem; margin: 0; padding: 0 0 .5rem; overflow-x: auto; }
.analytics-page .ga-bars li { position: relative; display: grid; grid-template-rows: 8rem auto; flex: 1 0 2rem; text-align: center; margin: 0; padding: 0; }
.analytics-page .ga-bars-dense li { flex-basis: 1.15rem; }
.ga-bar { height: var(--ga-height); width: 72%; align-self: end; justify-self: center; background: var(--sh-orange); border-radius: .25rem .25rem 0 0; }
.ga-sr-only { position: absolute; inset: 0 auto auto 0; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
.analytics-page .ga-campaign-table { min-width: 42rem; }
.analytics-page .ga-journey { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); list-style: none; padding: 0; margin: 0; gap: .75rem; }
.analytics-page .ga-journey li { display: grid; gap: .25rem; margin: 0; padding: .75rem; border: 1px solid var(--sh-border); border-radius: .5rem; }
@media (max-width: 640px) {
    .analytics-content { padding: 1rem; }
    .ga-grid, .ga-split { grid-template-columns: minmax(0, 1fr); }
    .analytics-page .ga-bars-dense li { flex-basis: 1.65rem; }
    .analytics-page { padding-inline: 0; }
    .analytics-page .sh-card__body, .analytics-page .sh-card__header { padding: 1rem; }
}
</style>
<x-admin.side-menu :sections="$sections" :section="$section" :accounts="$accounts" route="admin.analytics.index" :params="['days' => $days]">
<div class="analytics-page">
    <div class="report-controls">
        <form method="GET" action="{{ route('admin.analytics.index') }}">
            <input type="hidden" name="section" value="{{ $section }}">
            <label for="analytics-days">Period</label>
            <select name="days" id="analytics-days" class="sh-input"><option value="7" @selected($days === 7)>Last 7 days</option><option value="30" @selected($days === 30)>Last 30 days</option><option value="90" @selected($days === 90)>{{ __('admin_analytics.last_90') }}</option></select>
            <button class="sh-btn sh-btn--primary" type="submit">Apply</button>
            <button class="sh-btn sh-btn--ghost" type="submit" name="refresh" value="1">{{ __('admin_reports.refresh') }}</button>
        </form>
    </div>
    <p class="ga-muted">{{ __('admin_reports.scope') }}</p>
    <div id="analytics-report" aria-live="polite">
    @if($deferred)
        <p id="report-status">{{ __('admin_reports.loading') }}</p>
        <a id="report-fallback" href="{{ route('admin.analytics.index', ['section' => $section, 'days' => $days, 'load' => 1, 'refresh' => (int) $refresh]) }}">{{ __('admin_reports.load') }}</a>
    @else
    @if($section === 'overview')
    <p>{{ __('admin_analytics.database_period', ['days' => $days, 'end' => $totalsEnd]) }}</p>
    @php
        $cards = [];
        foreach (['accounts', 'successful_songs', 'failed_songs', 'success_rate', 'purchases', 'amount', 'credits'] as $metric) {
            $cards[__('admin_analytics.'.$metric)] = [$totals['current'][$metric], $totals['previous'][$metric]];
        }
    @endphp
    <div class="admin-stats">
    @foreach($cards as $label => [$current,$previous])
        <div class="sh-card admin-stat"><div class="sh-card__body"><div class="admin-stat__label">{{ $label }}</div><div class="admin-stat__number">{{ is_int($current) ? number_format($current) : $current }}</div><small>Previous: {{ is_int($previous) ? number_format($previous) : $previous }}</small></div></div>
    @endforeach
    </div>
    @if($giftCount !== null)
        <p><a href="{{ route('admin.gifts.index') }}">{{ __('gifts.admin_title') }}</a> · {{ number_format($giftCount) }}</p>
    @endif
    <p>{{ __('admin_analytics.summary_note') }}</p>
    @endif
    @isset($journeyRows)
        @include('pages.admin.partials.customer-journey')
    @endisset
    @if($section === 'by-language')
        @include('pages.admin.partials.language-analytics')
    @else
        @include('pages.admin.partials.google-analytics')
    @endif
    @if($section === 'traffic')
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
    @endif
    @endif
    </div>
</div>
</x-admin.side-menu>
<script>
(() => {
    const url = new URL(location.href);
    const anchor = {'#by-language': 'by-language', '#ga-realtime': 'now'}[url.hash];
    if (anchor && !url.searchParams.has('section')) {
        url.searchParams.set('section', anchor);
        location.replace(url);
        return;
    }
    if (url.searchParams.has('refresh')) {
        url.searchParams.delete('refresh');
        history.replaceState(null, '', url);
    }
    const link = document.getElementById('report-fallback');
    if (!link) return;
    link.hidden = true;
    fetch(link.href, {cache:'no-store'}).then(async response => {
        if (!response.ok) throw new Error();
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const content = html.getElementById('analytics-report');
        if (!content || content.querySelector('#report-fallback')) throw new Error();
        document.getElementById('analytics-report').replaceChildren(...content.childNodes);
    }).catch(() => {
        document.getElementById('report-status').textContent = @js(__('admin_reports.error'));
        link.hidden = false;
    });
})();
</script>
@endsection
