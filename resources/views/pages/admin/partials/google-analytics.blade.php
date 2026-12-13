@php
    $realtime = $analytics['realtime'] ?? [];
    $current = $analytics['current'] ?? [];
    $previous = $analytics['previous'] ?? [];
    $daily = $analytics['daily'] ?? [];
    $countries = $analytics['countries'] ?? [];
    $languages = $analytics['languages'] ?? [];
    $devices = $analytics['devices'] ?? [];
    $sources = $analytics['sources'] ?? [];
    $gaCampaigns = $analytics['campaigns'] ?? [];
    $pages = $analytics['pages'] ?? [];
    $landingPages = $analytics['landing_pages'] ?? [];
    $funnel = $analytics['funnel'] ?? [];
    $formatMetric = static function (string $metric, array $period): string {
        $value = $period[$metric] ?? null;
        if ($value === null) {
            return '—';
        }
        if ($metric === 'engagement') {
            return intdiv($value, 60).':'.str_pad((string) ($value % 60), 2, '0', STR_PAD_LEFT);
        }
        return number_format($value);
    };
@endphp

<section class="sh-section" aria-labelledby="ga-visitors-title">
    <h2 id="ga-visitors-title">{{ __('admin_analytics.google') }}</h2>
    <p class="ga-muted">{{ __('admin_analytics.google_period', ['days' => $days]) }}</p>
    <div class="ga-grid">
        @if($section === 'now')
        <x-admin.ga-card :title="__('admin_analytics.realtime')" :has-data="$realtime !== []" :description="__('admin_analytics.last_30_minutes')" id="ga-realtime">
            @if ($realtime !== [])
                <div class="admin-stat__number" data-ga-realtime>{{ number_format($realtime['visitors']) }}</div>
                <h4>{{ __('admin_analytics.realtime_countries') }}</h4>
                <x-admin.ga-ranking :rows="$realtime['countries']" />
            @endif
        </x-admin.ga-card>
        @endif
        @if($section === 'overview')
        <x-admin.ga-card :title="__('admin_analytics.overview')" :has-data="$current !== [] || $previous !== []">
            <dl class="ga-overview">
                @foreach (['visitors', 'new_visitors', 'sessions', 'engagement'] as $metric)
                    <div>
                        <dt>{{ __('admin_analytics.'.$metric) }}</dt>
                        <dd class="admin-stat__number">{{ $formatMetric($metric, $current) }}</dd>
                        <dd><small class="ga-muted">{{ __('admin_analytics.previous', ['value' => $formatMetric($metric, $previous)]) }}</small></dd>
                    </div>
                @endforeach
            </dl>
            @if ($current === [] || $previous === [])
                <small class="ga-muted">{{ __('admin_analytics.collecting') }}</small>
            @endif
        </x-admin.ga-card>
        @endif
        @if($section === 'overview')
        <x-admin.ga-card :title="__('admin_analytics.daily')" :has-data="$daily !== []" wide>
            @if ($daily !== [])
                @php($max = max(1, ...array_column($daily, 1)))
                <ol @class(['ga-bars', 'ga-bars-dense' => count($daily) > 7]) aria-label="{{ __('admin_analytics.daily') }}">
                    @foreach ($daily as [$label, $number])
                        @php($point = __('admin_analytics.chart_point', ['date' => $label, 'count' => number_format($number)]))
                        <li title="{{ $point }}">
                            <span class="ga-sr-only">{{ $point }}</span>
                            <span class="ga-bar" aria-hidden="true" style="--ga-height: {{ round($number / $max * 100, 2) }}%"></span>
                            @if (count($daily) <= 7 || $loop->first || $loop->last || $loop->iteration % 5 === 0)
                                <small aria-hidden="true">{{ $label }}</small>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.ga-card>
        @endif
        @if($section === 'countries')
        <x-admin.ga-card :title="__('admin_analytics.countries')" :has-data="$countries !== []">
            <x-admin.ga-ranking :rows="$countries" />
        </x-admin.ga-card>
        @endif
        @if($section === 'languages')
        <x-admin.ga-card :title="__('admin_analytics.language_device')" :has-data="$languages !== [] || $devices !== []">
            <div class="ga-split">
                <div>
                    <h4>{{ __('admin_analytics.languages') }}</h4>
                    <x-admin.ga-ranking :rows="$languages" />
                </div>
                <div>
                    <h4>{{ __('admin_analytics.devices') }}</h4>
                    @if ($devices !== [])
                        <dl class="ga-devices">
                            @foreach ($devices as $device => $sessions)
                                @php($share = round(100 * $sessions / array_sum($devices), 1))
                                <div>
                                    <dt>{{ __('admin_analytics.'.$device) }}</dt>
                                    <dd>{{ number_format($share, 1) }}%</dd>
                                    <meter min="0" max="100" value="{{ $share }}" aria-label="{{ __('admin_analytics.'.$device) }}"></meter>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <small class="ga-muted">{{ __('admin_analytics.collecting') }}</small>
                    @endif
                </div>
            </div>
        </x-admin.ga-card>
        @endif
        @if($section === 'traffic')
        <x-admin.ga-card :title="__('admin_analytics.sources')" :has-data="$sources !== []" wide>
            <x-admin.ga-ranking :rows="$sources" />
        </x-admin.ga-card>
        @endif
        @if($section === 'traffic')
        <x-admin.ga-card :title="__('admin_analytics.ga_campaigns')" :has-data="$gaCampaigns !== []" wide>
            @if ($gaCampaigns !== [])
                <div class="analytics-table-scroll" role="region" aria-label="{{ __('admin_analytics.ga_campaigns') }}" tabindex="0">
                    <table class="sh-table ga-campaign-table">
                        <thead><tr>
                            @foreach (['campaign', 'sessions', 'key_signups', 'key_purchases', 'purchase_revenue', 'ad_cost'] as $column)
                                <th scope="col">{{ __('admin_analytics.'.$column) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach ($gaCampaigns as $campaign)
                            <tr>
                                <th scope="row">{{ $campaign['name'] }}</th>
                                <td>{{ number_format($campaign['sessions']) }}</td>
                                <td>{{ $campaign['sign_up'] === null ? '—' : number_format($campaign['sign_up']) }}</td>
                                <td>{{ $campaign['purchase'] === null ? '—' : number_format($campaign['purchase']) }}</td>
                                <td>{{ number_format($campaign['revenue'], 2) }} USD</td>
                                <td>{{ isset($campaign['cost']) ? number_format($campaign['cost'], 2).' USD' : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @unless ($analytics['ad_cost'] ?? false)
                <x-slot:footer><p class="ga-muted">{{ __('admin_analytics.link_ads') }}</p></x-slot:footer>
            @endunless
        </x-admin.ga-card>
        @endif
        @if($section === 'pages')
        <x-admin.ga-card :title="__('admin_analytics.pages_title')" :has-data="$pages !== [] || $landingPages !== []" wide>
            <div class="ga-split">
                <div>
                    <h4>{{ __('admin_analytics.pages') }}</h4>
                    <x-admin.ga-ranking :rows="$pages" />
                </div>
                <div>
                    <h4>{{ __('admin_analytics.landing_pages') }}</h4>
                    <x-admin.ga-ranking :rows="$landingPages" />
                </div>
            </div>
        </x-admin.ga-card>
        @endif
        @if($section === 'journey')
        <x-admin.ga-card :title="__('admin_analytics.funnel')" :has-data="$funnel !== []" :description="__('admin_analytics.funnel_note')" wide>
            <ol class="ga-journey">
                @php($last = null)
                @foreach ($funnel as $step => $number)
                    <li>
                        <span>{{ __('admin_analytics.step_'.$step) }}</span>
                        <strong>{{ number_format($number) }}</strong>
                        @if ($last !== null)
                            <small class="ga-muted">{{ __('admin_analytics.step_share', ['share' => $last > 0 ? number_format(100 * $number / $last, 1).'%' : '—']) }}</small>
                        @endif
                    </li>
                    @php($last = $number)
                @endforeach
            </ol>
        </x-admin.ga-card>
        @endif
    </div>
</section>
