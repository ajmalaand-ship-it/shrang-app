<form method="POST" action="{{ route($pronunciationRoute.'words.meanings') }}" data-next="{{ max(2, count($choices)) }}">
    @csrf
    <input type="hidden" name="editing" value="{{ $item ? 1 : 0 }}">
    <label>{{ __('admin_pronunciation.base_word') }}
        <input class="sh-input" name="word" required maxlength="80" dir="rtl" value="{{ $item->word ?? '' }}" @readonly($item)>
    </label>
    @foreach(array_pad($choices, 2, []) as $i => $reading)
        <div class="actions" data-meaning>
            <label>{{ __('admin_pronunciation.vowelled') }}
                <input class="sh-input" name="readings[{{ $i }}][marked]" required maxlength="160" dir="rtl" value="{{ $reading['marked'] ?? '' }}">
            </label>
            <label>{{ __('admin_pronunciation.hint') }}
                <input class="sh-input" name="readings[{{ $i }}][hint]" required maxlength="100" dir="auto" value="{{ $reading['hint'] ?? '' }}">
            </label>
            <button type="button" data-remove-meaning class="sh-btn sh-btn--ghost" @if($i < 2) hidden @endif>{{ __('admin_pronunciation.remove') }}</button>
        </div>
    @endforeach
    <div class="actions" data-meaning-actions>
        <button type="button" data-more-meaning class="sh-btn sh-btn--ghost">{{ __('admin_pronunciation.more') }}</button>
        <button class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.row_save') }}</button>
    </div>
</form>
