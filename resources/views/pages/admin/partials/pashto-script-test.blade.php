@if($scriptTest['songs'])
    <h2 id="script-test">Script test</h2>
    <section class="sh-card" id="sixty-script" data-sixty-poem>
        <div class="sh-card__body">
            @include('pages.admin.partials.pashto-song-cards', ['id' => 'script', 'review' => $scriptTest])
            <details>
                <summary>A · Pashto script with Pro harakat</summary>
                <p lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $scriptTest['texts']['A'] ?? '' }}</p>
            </details>
            <details>
                <summary>B · Owner harakat</summary>
            </details>
            <details>
                <summary>C · Devanagari</summary>
                <p lang="ps-Deva" dir="ltr" style="white-space:pre-wrap">{{ $scriptTest['texts']['C'] ?? '' }}</p>
            </details>
        </div>
    </section>
@endif
