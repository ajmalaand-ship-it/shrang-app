@php($builtIn = in_array($row['original'] ?? '', $defaultLetters, true))
<tr>
    <td>
        @if(! empty($row['original']))
            <input type="hidden" data-original-letter name="sounds[{{ $i }}][original]" value="{{ $row['original'] }}">
        @endif
        <input class="sh-input letter-input" name="sounds[{{ $i }}][letter]" value="{{ $row['letter'] ?? '' }}"
        aria-label="Letter" lang="ps" dir="rtl" maxlength="1" required @readonly($builtIn)></td>
    <td><input class="sh-input sound-note" name="sounds[{{ $i }}][note]" value="{{ $row['note'] ?? '' }}" aria-label="Sound note" dir="auto" maxlength="200"></td>
    @foreach(['eastern' => 'Eastern replacement', 'kandahari' => 'Kandahari replacement'] as $key => $label)
        <td><input class="sh-input letter-input" name="sounds[{{ $i }}][{{ $key }}]" value="{{ $row[$key] ?? '' }}"
            aria-label="{{ $label }}" lang="ps" dir="rtl" maxlength="1"></td>
    @endforeach
    <td>
        <input type="hidden" name="sounds[{{ $i }}][enabled]" value="0">
        <label class="choice"><input type="checkbox" name="sounds[{{ $i }}][enabled]" value="1" role="switch"
            aria-label="Enable letter sound {{ $row['letter'] ?? '' }}" @checked($row['enabled'] ?? false)>On</label>
    </td>
    <td>@unless($builtIn)<button type="button" data-remove-letter class="sh-btn sh-btn--ghost">Remove</button>@endunless</td>
</tr>
