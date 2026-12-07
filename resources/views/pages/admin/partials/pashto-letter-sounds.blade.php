<section data-pashto-panel="letter-sounds" id="letter-sounds" class="sh-card" aria-labelledby="letter-sounds-heading">
    <h2 id="letter-sounds-heading">Letter sounds</h2>
    @include('pages.admin.partials.pashto-card-message', ['card' => 'letter-sounds'])
    <p class="sh-text-muted">Keep a letter by leaving its replacement empty. Switching a row off also skips its sound note.</p>
    <form method="POST" action="{{ route('admin.pashto-pronunciation.sounds') }}">
        @csrf
        <div class="table-scroll">
            <table class="admin-page__table">
                <thead><tr><th>Letter</th><th>Sound note (to harakat AI)</th><th>Lyria gets · Eastern</th><th>Lyria gets · Kandahari</th><th>On</th><th></th></tr></thead>
                <tbody id="pashto-sound-rows">
                    @php
                        $storedRows = array_map(fn ($row) => [...$row, 'original' => $row['letter']], $controls['sounds']);
                        $removedLetters = array_filter((array) old('removed', []), 'is_string');
                        $rows = collect((array) old('sounds', $storedRows))
                            ->filter(fn ($row) => is_array($row))
                            ->map(fn ($row) => array_filter($row, fn ($value) => is_scalar($value) || $value === null));
                        $shown = [...$rows->pluck('original')->filter(), ...$removedLetters];
                        $rows = $rows->concat(collect($storedRows)->reject(fn ($row) => in_array($row['original'], $shown, true)))->values();
                    @endphp
                    @foreach($rows as $i => $row)
                        @include('pages.admin.partials.pashto-letter-row', ['row' => $row, 'i' => $i])
                    @endforeach
                </tbody>
            </table>
        </div>
        <div id="pashto-removed-letters">
            @foreach($removedLetters as $letter)
                <input type="hidden" name="removed[]" value="{{ $letter }}">
            @endforeach
        </div>
        <div class="actions">
            <button type="button" id="pashto-add-letter" class="sh-btn sh-btn--ghost">+ Add letter</button>
            <button class="sh-btn sh-btn--primary">Save letter sounds</button>
            <button name="action" value="reset" class="sh-btn sh-btn--ghost" formnovalidate>Reset to default</button>
        </div>
    </form>
    <template id="pashto-sound-template">
        @include('pages.admin.partials.pashto-letter-row', ['row' => ['enabled' => true], 'i' => '__row__'])
    </template>
</section>
