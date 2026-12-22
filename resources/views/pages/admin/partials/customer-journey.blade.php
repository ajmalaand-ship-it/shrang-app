<section class="sh-card sh-section" data-journey-report>
    <div class="sh-card__header">{{ __('journey.title') }} · {{ $journeyRange }}</div>
    <div class="sh-card__body">
        @foreach(['local'=>$journeyRows, 'google'=>$analytics['signals'] ?? []] as $group=>$rows)
            <h3>{{ __('journey.'.$group) }}</h3>
            <p>{{ __('journey.'.($group === 'local' ? 'scope' : 'consent')) }}</p>
            @if($rows)
                <div class="analytics-table-scroll">
                    <table class="admin-table" style="width:100%;text-align:start">
                        <thead><tr>
                            <th scope="col" style="text-align:start">{{ __('journey.measure') }}</th>
                            <th scope="col">{{ __('journey.events') }}</th>
                            <th scope="col">{{ __('journey.'.($group === 'local' ? 'customers' : 'ga_users')) }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach($rows as $key=>$row)
                            <tr>
                                <th scope="row" style="text-align:start;font-weight:400;white-space:normal">@if(preg_match('/^(ga_invite_(?:visible|selected))_(create|studio|length|cover|version)$/', $key, $match))
                                        {{ __('journey.'.$match[1]) }} · {{ __('offer.'.$match[2]) }}
                                    @else
                                        {{ __('journey.'.$key) }}
                                    @endif</th>
                                @foreach(['events','users'] as $column)
                                    <td style="text-align:center">{{ $row === null ? '—' : number_format($row[$column]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($group === 'local')
                    @foreach(['songs','orders_note','payments'] as $note)<p>{{ __('journey.'.$note) }}</p>@endforeach
                @endif
            @else
                <p>{{ __('journey.missing') }}</p>
            @endif
        @endforeach
    </div>
</section>
