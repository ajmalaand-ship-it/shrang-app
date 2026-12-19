<div data-row-edit hidden>
    <label>{{ __('admin_pronunciation.row_marked') }}
        <input class="sh-input" data-marked dir="rtl" lang="{{ $dari ? 'fa-AF' : 'ps' }}" maxlength="300" value="{{ $reading }}">
    </label>
    <label>{{ __('admin_pronunciation.row_sing_as') }}
        <input class="sh-input" data-sing dir="rtl" lang="{{ $dari ? 'fa-AF' : 'ps' }}" maxlength="300" value="{{ $entry->sing_as ?? '' }}">
    </label>
    <div class="actions">
        <button type="button" data-row-op="correct" class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.row_save') }}</button>
        <button type="button" data-row-op="cancel" class="sh-btn sh-btn--ghost">{{ __('admin_pronunciation.row_cancel') }}</button>
            <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', array_replace(request()->only('search', 'source', 'letter', 'page'), ['correct' => $entry->word])) }}#word-editor" data-more-word @if(($entry->source ?? '') !== 'admin') hidden @endif>{{ __('admin_pronunciation.more_actions') }}</a>
    </div>
</div>
