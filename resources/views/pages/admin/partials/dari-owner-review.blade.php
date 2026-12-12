@php
    $readings = json_decode(file_get_contents(database_path('data/kabuli-dari-review.json')), true, flags: JSON_THROW_ON_ERROR);
    $resolved = \Illuminate\Support\Facades\DB::table('dari_words')
        ->whereIn('word', array_keys($readings))
        ->whereIn('source', ['admin', \App\Services\Pashto\WordDictionary::NOT_GUIDED])
        ->pluck('word')->flip()->all();
    $pending = array_diff_key($readings, $resolved);
@endphp
@if($pending)
    <details class="pashto-card" open>
        <summary>{{ __('admin_pronunciation.owner_review') }} ({{ count($pending) }})</summary>
        <div class="table-scroll">
            <table class="admin-page__table" style="table-layout:fixed; min-width:0">
                <thead>
                    <tr>
                        <th>{{ __('admin_pronunciation.owner_reading') }}</th>
                        <th>{{ __('admin_pronunciation.ai_reading') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pending as $word => $versions)
                        <tr>
                            @foreach($versions as $version)
                                <td>
                                    <bdi style="font-size:1.25rem" lang="fa-AF" dir="rtl">{{ $version['marked'] }}</bdi>
                                    <bdi dir="ltr">{{ $version['sound'] }}</bdi>
                                    <br><span>{{ __('admin_pronunciation.reading_group', ['number' => $version['group']]) }}</span>
                                    <form method="POST" action="{{ route('admin.dari-pronunciation.words.save') }}#dictionary">
                                        @csrf
                                        <input type="hidden" name="word" value="{{ $word }}">
                                        <input type="hidden" name="marked" value="{{ $version['marked'] }}">
                                        <input type="hidden" name="sing_as" value="{{ $version['hint'] }}">
                                        <button style="padding-inline:.75rem" class="sh-btn sh-btn--ghost" type="submit">{{ __('admin_pronunciation.use_reading') }}</button>
                                    </form>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endif
