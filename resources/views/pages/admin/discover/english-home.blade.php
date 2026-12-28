<form class="sh-card sh-card__body" method="post" action="{{ route('admin.discover.homepage') }}">
    @csrf
    <input type="hidden" name="scope" value="{{ App\Services\HomepageContent::WORLD }}">
    <h3>{{ __('showcase.english_home') }}</h3>
    @foreach($world as $code => $row)
        @php($pick = $row['pick'])
        <div class="pick-row">
            <bdi style="width:9rem">{{ array_column(config('interface.locales'), 'name', 'song_default')[$code] }}</bdi>
            <img @if($pick) src="{{ App\Services\CardCover::url($pick->mediaAssets->firstWhere('type', 'cover_image'), 480) }}" @else hidden @endif
                 loading="lazy" width="44" height="44" alt="" style="object-fit:cover;border-radius:8px">
            <button type="button" class="sh-btn sh-btn--ghost" aria-label="{{ __('ui.common.play') }}"
                    @if($pick) data-preview="{{ route('admin.discover.preview', $pick->mediaAssets->firstWhere('type', 'song_audio')) }}"
                    data-preview-title="{{ $pick->public_display_title }}" @else hidden @endif>▶</button>
            <div class="pick-title">
                <bdi>{{ $pick?->public_display_title ?? __('showcase.omit_pick') }}</bdi>
                <select hidden class="sh-input" name="songs[{{ $code }}]" aria-label="{{ $scopes[$code] }}" dir="auto">
                    <option value="">{{ __('showcase.omit_pick') }}</option>
                    @foreach($row['choices'] as $choice)
                        @php($audio = $choice->mediaAssets->firstWhere('type', 'song_audio'))
                        <option value="{{ $choice->id }}" @selected($choice->is($pick))
                            data-cover="{{ App\Services\CardCover::url($choice->mediaAssets->firstWhere('type', 'cover_image'), 480) }}"
                            data-url="{{ route('admin.discover.preview', $audio) }}">{{ $choice->public_display_title }} · {{ gmdate('i:s', round($audio->duration_seconds)) }}</option>
                    @endforeach
                </select>
            </div>
            @if($row['choices']->isNotEmpty())
                <button type="button" class="sh-btn sh-btn--ghost" data-change-pick>{{ __('showcase.change_pick') }}</button>
            @endif
        </div>
    @endforeach
    <button class="sh-btn sh-btn--primary" style="margin-top:1rem">{{ __('showcase.apply_picks') }}</button>
</form>
<script>
document.querySelectorAll('[data-change-pick]').forEach(change => {
    const row = change.closest('.pick-row');
    const select = row.querySelector('select');
    const image = row.querySelector('img');
    const play = row.querySelector('button');
    change.onclick = () => {
        change.hidden = select.previousElementSibling.hidden = true;
        select.hidden = false;
        select.focus();
        if (select.showPicker) select.showPicker();
    };
    select.onchange = () => {
        const option = select.selectedOptions[0];
        image.hidden = play.hidden = !option.value;
        if (option.value) {
            image.src = option.dataset.cover;
            play.dataset.preview = option.dataset.url;
            play.dataset.previewTitle = option.textContent;
        }
    };
});
</script>
