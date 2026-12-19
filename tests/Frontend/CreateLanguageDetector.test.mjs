import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {tappaFit, ghazalFit, countLyricsWords, fittingLyricLines, measureLyrics, detectLyricsScript, isMismatch} from '../../resources/js/create-language-detector.js';

// PHP owns the configuration; both implementations exercise the same cases.
const root = new URL('../../', import.meta.url);
const config = JSON.parse(execFileSync('php', ['-r', "require 'vendor/autoload.php'; echo json_encode((new App\\Services\\LyricsLanguageDetector)->clientConfig());"], {cwd: root, encoding: 'utf8'}));
const cases = JSON.parse(readFileSync(new URL('../Fixtures/lyrics-script-cases.json', import.meta.url), 'utf8'));
assert.equal(config.minimumLetters, 10);
assert.equal(config.dominance, 0.6);
assert.deepEqual(Object.keys(config), ['ignoredCharacterRanges', 'languageMarkers', 'minimumLetters', 'dominance', 'labels', 'languageScripts']);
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

const lengthRules = JSON.parse(execFileSync('php', ['-r', "require 'app/Services/SongContentRetry.php'; echo json_encode(App\\Services\\SongContentRetry::lengthRules());"], {cwd: root, encoding: 'utf8'}));
const poem = [22, 22, 22, 22, 22, 22, 23, 23].map(length => '花'.repeat(length)).join('\n');
assert.equal(countLyricsWords(poem), 8);
assert.deepEqual(measureLyrics(poem, lengthRules.ja), {units: 178, latin: 0, words: 81});
assert.equal(fittingLyricLines(poem, 30, lengthRules.ja), 3);
assert.deepEqual(measureLyrics('[Verse] 風、空 blue sky', lengthRules.ja), {units: 2, latin: 2, words: 3});
assert.deepEqual(measureLyrics('사랑사랑, blue sky', lengthRules.ko), {units: 4, latin: 2, words: 4});

const limits = {slow: 3, fast: 4};
const ghazalPoem = 'زما دل\nستا دل\n'.repeat(5);
assert.equal(ghazalFit(ghazalPoem, 'ps', '', limits), 3);
assert.equal(ghazalFit(ghazalPoem, 'fa', 'fast_ghazal', limits), 4);
assert.equal(ghazalFit(ghazalPoem, 'fa_ir', 'persian_ghazal', limits), null);
assert.equal(ghazalFit(ghazalPoem, 'ur', 'ghazal', {slow: 5}), 0);
assert.equal(ghazalFit(('دل '.repeat(17) + '\n').repeat(10), 'fa_af', 'dari_ghazal', limits), 2);

const tappaLimits = {tappa: 7, modern_tappa: 8, tappa_30: 1, tappa_60: 3};
const pairs = ('دل '.repeat(9)+'\n'+'ګل '.repeat(13)+'\n\n').repeat(8);
assert.equal(tappaFit(pairs, 'ps', 'tappa', '180', tappaLimits), 7);
assert.equal(tappaFit(pairs, 'ps', 'modern_tappa', '180', tappaLimits), 0);
assert.equal(tappaFit(pairs + 'extra', 'ps', 'modern_tappa', '180', tappaLimits), 8);
assert.equal(tappaFit(pairs, 'ps', '', '60', tappaLimits), 3);
assert.equal(tappaFit(pairs, 'ps', 'modern_tappa', '30', tappaLimits), 1);
assert.equal(tappaFit(pairs, 'ps', 'slow_ghazal', '180', tappaLimits), null);
assert.equal(tappaFit('ټپې\n' + pairs, 'ps', 'modern_tappa', '180', tappaLimits), 0);
assert.equal(tappaFit('دل '.repeat(9)+'\n'+pairs, 'ps', 'modern_tappa', '180', tappaLimits), 8);
