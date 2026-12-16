<a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index', ['duplicates' => 1]) }}#dictionary">{{ __('admin_pronunciation.duplicates') }}</a>
@if(request()->boolean('duplicates'))
    <h3>{{ __('admin_pronunciation.duplicates') }} ({{ $duplicates->count() }})</h3>
    @forelse($duplicates as $base => $versions)
        <details class="word-box">
            <summary><bdi dir="rtl">{{ $base }}</bdi> ({{ $versions->count() }})</summary>
            @foreach($versions as $version)
                @php($used = $selectedReadings[$dictionary->wordKey($version->word)] ?? null)
                <form class="actions" method="POST" action="{{ route($pronunciationRoute.'words.keep') }}"
                      data-confirm-word="{{ __('admin_pronunciation.confirm_keep') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="word" value="{{ $version->word }}">
                    <input type="hidden" name="source" value="{{ $version->source }}">
                    <input type="hidden" name="snapshot" value="{{ $dictionary::snapshot($versions) }}">
                    <input type="hidden" name="confirmed" value="0">
                    <span>{{ $version->source }}</span>
                    <bdi dir="rtl">{{ $version->typed_word ?? $version->word }}</bdi> →
                    <bdi dir="rtl">{{ $version->marked }}</bdi>
                    @if($version->sing_as !== null) → <bdi dir="rtl">{{ $version->sing_as }}</bdi> @endif
                    @if($used && $used['source'] === $version->source && $used['word'] === $version->word)
                        <strong>{{ __('admin_pronunciation.current', ['word' => $version->word]) }}</strong>
                    @endif
                    <button class="sh-btn sh-btn--ghost">{{ __('admin_pronunciation.keep') }}</button>
                </form>
            @endforeach
        </details>
    @empty
        <p>{{ __('admin_pronunciation.none') }}</p>
    @endforelse
@endif
