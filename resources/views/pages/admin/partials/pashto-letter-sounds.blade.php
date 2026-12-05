<section id="letter-sounds" class="sh-card" aria-labelledby="letter-sounds-heading">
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
    <script>
        (() => {
            const rows = document.getElementById('pashto-sound-rows');
            const removed = document.getElementById('pashto-removed-letters');
            const template = document.getElementById('pashto-sound-template');
            const message = (text, type) => rows.dispatchEvent(new CustomEvent('pashto-message', {
                bubbles: true, detail: {card: 'letter-sounds', message: text, type}
            }));
            let nextIndex = rows.rows.length;
            document.getElementById('pashto-add-letter').addEventListener('click', () => {
                if (rows.rows.length >= 100) {
                    message('You can save up to 100 letter sounds.', 'danger');
                    return;
                }
                const row = template.content.cloneNode(true);
                const index = nextIndex++;
                row.querySelectorAll('[name]').forEach(input => {
                    input.name = input.name.replace('__row__', index);
                });
                rows.append(row);
                rows.lastElementChild.querySelector('input[required]').focus();
                message('Letter row added. Save letter sounds to apply it.');
            });
            rows.addEventListener('click', event => {
                const remove = event.target.closest('[data-remove-letter]');
                if (!remove) return;
                const row = remove.closest('tr');
                const original = row.querySelector('[data-original-letter]');
                if (original) {
                    const field = document.createElement('input');
                    field.type = 'hidden';
                    field.name = 'removed[]';
                    field.value = original.value;
                    removed.append(field);
                }
                row.remove();
                message(original ? 'Letter marked for removal. Save letter sounds to apply it.' : 'Unsaved letter row removed.');
            });
        })();
    </script>
</section>
