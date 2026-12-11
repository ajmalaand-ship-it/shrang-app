<details>
    <summary class="sh-btn sh-btn--ghost">Remove</summary>
    <p>Remove <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">{{ $entry->typed_word ?? $entry->word }}</bdi>? Shrang will stop guiding this word.</p>
    <form method="POST" action="{{ route($pronunciationRoute.'words.not-guided') }}" class="actions">
        @csrf
        <input type="hidden" name="word" value="{{ $entry->word }}">
        <input type="hidden" name="confirmed" value="1">
        <button class="sh-btn sh-btn--danger">Confirm removal</button>
        <button type="button" class="sh-btn sh-btn--ghost" data-cancel-guidance>Cancel</button>
    </form>
</details>
