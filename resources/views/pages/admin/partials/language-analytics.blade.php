<section class="sh-card sh-section" id="by-language">
    <div class="sh-card__header">{{ __('admin_analytics.by_language') }}</div>
    <div class="sh-card__body">
        @if(!$byLanguage['ga'])
            <p>{{ __('admin_analytics.ga4') }} · {{ __('admin_analytics.disconnected') }}</p>
        @endif
        @if(!$byLanguage['search'])
            <p class="search-connection">{{ __('admin_analytics.search_console') }} · <strong>{{ __('admin_analytics.disconnected') }}</strong>
                @if($byLanguage['email'])
                    {{ __('admin_analytics.search_help', ['email' => $byLanguage['email']]) }}
                @endif
            </p>
        @endif
        <div class="analytics-table-scroll" role="region" aria-label="{{ __('admin_analytics.by_language') }}" tabindex="0">
            <table class="sh-table language-table">
                <thead><tr>
                    @foreach(['language','visitors','views','clicks','impressions','signups','songs','payments','revenue'] as $label)
                        <th scope="col">{{ __('admin_analytics.'.$label) }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach($byLanguage['rows'] as $row)
                        <tr>
                            <th scope="row">{{ $row['name'] }} <small>/{{ $row['code'] }}</small></th>
                            @foreach(['visitors','views','clicks','impressions','signups','songs','payments'] as $key)
                                @php($best = in_array($key, ['signups','payments'], true) && $row[$key] > 0 && $row[$key] === $byLanguage[$key])
                                <td @class(['language-best' => $best])>
                                    @if($best)<span role="img" aria-label="{{ __('admin_analytics.top') }}">★</span>@endif
                                    {{ $row[$key] === null ? '—' : number_format($row[$key]) }}
                                </td>
                            @endforeach
                            <td>{{ '$'.number_format($row['cents'] / 100, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="ga-muted">{{ __('admin_analytics.language_live') }}
            @if($byLanguage['estimated'])
                {{ __('admin_analytics.language_estimate', ['count' => number_format($byLanguage['estimated'])]) }}
            @endif
        </p>
        <p class="ga-muted">{{ __('admin_analytics.language_period', ['days' => $days]) }}</p>
    </div>
</section>
