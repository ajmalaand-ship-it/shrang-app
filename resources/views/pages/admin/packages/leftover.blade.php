@php
    $plan = app(\App\Services\PricingService::class)->context();
    $cost = $plan['credit_cost_song_180'];
    $offers = [[__('plan.free'), $plan['free_tier_bonus']]];
    foreach ($packages as $package) {
        $offers[] = [$package->name, (int) $package->credits];
    }
@endphp
<div class="sh-card" id="leftover-check">
    <div class="sh-card__header">{{ __('plan.check') }}</div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-table">
            <thead><tr>
                @foreach(['offer', 'credits', 'songs', 'left'] as $heading)
                    <th scope="col">{{ __('plan.'.$heading) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach($offers as [$name, $credits])
                    @php($left = $cost > 0 ? $credits % $cost : null)
                    <tr>
                        <th scope="row">{{ $name }}</th>
                        <td>{{ $credits }}</td>
                        <td>{{ $cost > 0 ? intdiv($credits, $cost) : '—' }}</td>
                        <td>{{ $left ?? '—' }} @if($left)<span role="img" aria-label="{{ __('plan.left') }}">⚠️</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
