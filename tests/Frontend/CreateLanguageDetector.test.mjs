import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {countLyricsWords, fittingLyricLines, detectLyricsScript, isMismatch} from '../../resources/js/create-language-detector.js';

// PHP owns the configuration; both implementations exercise the same cases.
const root = new URL('../../', import.meta.url);
const config = JSON.parse(execFileSync('php', ['-r', "require 'app/Services/LyricsCharacterCount.php'; require 'app/Services/LyricsLanguageDetector.php'; echo json_encode((new App\\Services\\LyricsLanguageDetector)->clientConfig());"], {cwd: root, encoding: 'utf8'}));
const cases = JSON.parse(readFileSync(new URL('../Fixtures/lyrics-script-cases.json', import.meta.url), 'utf8'));
assert.equal(config.minimumLetters, 10);
assert.equal(config.dominance, 0.6);
assert.deepEqual(Object.keys(config), ['ignoredCharacterRanges', 'minimumLetters', 'dominance', 'labels', 'languageScripts']);
for (const row of cases) {
    const detected = detectLyricsScript(row.text, config, row.selected);
    assert.equal(detected?.script ?? null, row.script, row.name);
    assert.equal(isMismatch(detected, row.selected, config), row.warn, row.name);
    if (detected) assert.equal('language' in detected, false);
}
console.log(JSON.stringify({result: 'PASS', cases: cases.length, sharedPHPConfig: true}));

assert.equal(countLyricsWords('[Verse 2] Hello, world! [Chorus]\n\n'), 2);
assert.equal(countLyricsWords('[Intro] پښتو، ژبه! [Outro]'), 2);
assert.equal(countLyricsWords('یہ ایک خوبصورت شام ہے۔'), 5);
assert.equal(countLyricsWords('هَذِهِ أُغْنِيَةٌ، جَمِيلَةٌ!'), 3);
assert.equal(countLyricsWords('[Instrumental break] こんにちは 世界'), 2);
assert.equal(countLyricsWords('[Bridge] … [Pre-Chorus]'), 0);

assert.equal(fittingLyricLines('[Verse 1]\r\nA long first line with more words\r\n\r\n[Chorus]\r\nShort next line', 5), 1);

const stanzas = '[Verse 1]\r\nOne two\r\nThree four\r\n \t\r\n[Chorus]\r\nFive six\r\nSeven eight nine';
assert.equal(fittingLyricLines(stanzas, 6), 2);
assert.equal(fittingLyricLines(stanzas, 3), 1);
