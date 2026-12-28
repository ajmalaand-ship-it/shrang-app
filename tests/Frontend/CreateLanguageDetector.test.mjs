import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {openMusicSeconds, omittedLines, cleanSongLines, cleanLyrics, lyricChecks, ghazalOmission, fitWrittenLyrics, chaharparehFit, tappaFit, ghazalFit, countLyricsWords, fittingLyricLines, measureLyrics, detectLyricsScript, isMismatch} from '../../resources/js/create-language-detector.js';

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
assert.equal(ghazalFit(ghazalPoem, 'ps', '', limits), null);
assert.equal(ghazalFit('غزل\n'+ghazalPoem, 'ps', 'modern_ghazal', limits), null);
assert.equal(ghazalFit(ghazalPoem, 'fa', 'modern_ghazal', limits), null);
assert.equal(ghazalFit(ghazalPoem, 'fa', 'fast_ghazal', limits), 4);
assert.equal(ghazalFit(ghazalPoem, 'fa_ir', 'persian_ghazal', limits), null);
assert.equal(ghazalFit(ghazalPoem, 'ur', 'ghazal', {slow: 5}), 0);
assert.equal(ghazalFit(('دل '.repeat(17) + '\n').repeat(10), 'fa_af', 'dari_ghazal', limits), 2);

const stanzaLimits = {chaharpareh_180: 5, chaharpareh_60: 2, chaharpareh_30: 1};
const stanza = 'one\ntwo\nthree\nfour\n';
const fitStanzas = (text, seconds) => chaharparehFit(text, 'ps', 'chaharpareh', seconds, stanzaLimits);
assert.equal(fitStanzas('Title\n\n' + stanza.repeat(4), '180'), 'all');
assert.equal(fitStanzas(stanza.repeat(5), '180'), 'omitted');
assert.equal(fitStanzas(stanza.repeat(2), '60'), 'all');
assert.equal(fitStanzas(stanza + '\nextra', '30'), 'omitted');
assert.equal(fitStanzas('one\ntwo\n\nthree\nfour', '60'), 'required');
assert.equal(chaharparehFit(stanza.repeat(2), 'ur', 'modern_chaharpareh', '30', stanzaLimits), 'omitted');
assert.equal(chaharparehFit(stanza, 'fa', 'fast_ghazal', '180', stanzaLimits), null);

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

const verse = 'Night is falling\nBirds are calling\nRain is near\nSkies are clear';
const hook = 'Take me home\nNever roam';
const draft = '[Verse 1]\n' + verse + '\n[Chorus]\n' + hook + '\n[Verse 2]\n' + verse;
assert.equal(fitWrittenLyrics(draft, 30, 30), 'Night is falling\nBirds are calling\n' + hook);
assert.equal(fitWrittenLyrics(draft, 60, 50), 'Night is falling\nBirds are calling\n' + hook + '\nRain is near\nSkies are clear');
assert.equal(fitWrittenLyrics(draft, 180, 150), draft);
assert.equal(fitWrittenLyrics(verse, 30, 6), 'Night is falling\nBirds are calling');

// Synthetic parallels to ad745643 and the three lost first breaks. No member text in fixtures.
const description = 'Gentle Pashto female singer, mellow folk music, brushed drums and a lilting rhythm, gentle room echo. Solo voice with a quiet beat.';
for (const prefix of [description, 'Pashto female vocal, soft strings, slow rhythm.', 'ښځینه غږ، د اتڼ موسیقي.']) {
    const issues = lyricChecks('First.Next\n' + prefix + 'د مینې کیسې');
    assert.deepEqual(issues.map(i => i.kind), ['sound', 'join']);
    assert.equal(issues[0].value, prefix);
    assert.equal(issues[1].cut, 6);
}
for (const [size, ending] of [[37,'رڼا'],[37,'ښکاره'],[25,'رڼا']]) {
    const line = 'ب'.repeat(size - ending.length - 1) + ' ' + ending;
    const joined = [line + line, line, line, line, line].join('\u2028');
    assert.equal(lyricChecks(joined)[0].cut, size);
}
assert.deepEqual(lyricChecks('[Chorus]\n[وروستی کورس]\n' + ghazalPoem), []);
assert.deepEqual(lyricChecks('Dr.Smith\nwww.example.com\nThe piano sings\nI hear your voice'), []);
assert.equal(lyricChecks('abcdefghij\nabcdefghij\nzyxwvutsrqponmlkjihg\nabcdefghij')[0].cut, 0);
for (const [lang, style] of [['ps','slow_ghazal'],['fa_af','dari_ghazal'],['ur','ghazal']]) {
    assert.deepEqual(ghazalOmission(ghazalPoem, lang, style, 180, limits), {sung:3, left:2});
    assert.deepEqual(ghazalOmission(ghazalPoem, lang, style, 30, limits, {30:9}), {sung:2, left:3});
    assert.equal(ghazalOmission(ghazalPoem, lang, style, 60, limits, {60:20}), null);
}
assert.equal(ghazalOmission(ghazalPoem, 'ps', 'tappa', 180, limits), null);
assert.equal(ghazalOmission(ghazalPoem, 'ps', 'modern_ghazal', 60, limits), null);

const marked = 'مِی\u200cرَوَم';
const fromChat = '“**First, line!**  \r\n__Second__\r## Third\u2028> Fourth\u2029• Fifth\u0085۶. Sixth\v' +
    '7) ' + marked + '\n\n\n\n[وروستی کورس]\n' + '\x60Last\x60\n🍁\n#بیتونه\n؟\n@someone\nhttps://example.org”';
assert.equal(cleanLyrics(fromChat), 'First, line!\nSecond\nThird\nFourth\nFifth\nSixth\n' + marked + '\n\n[وروستی کورس]\nLast');
assert.equal(cleanLyrics('🇦🇫👨‍👧1️⃣\nA🍁B\u200b! @test\n[Chorus]\nHello, world!'), 'A B!\n[Chorus]\nHello, world!');
const pair = 'د بام پر سر چا څراغ روښانه کړ؟ د سین پر غاړه چا څراغ روښانه کړ؟';
const other = 'د شنو پاڼو په منځ کې د مرغیو یوې وړې ډلې زموږ زوړ باغ بیا روښانه کړ؟';
const joinedPair = lyricChecks(pair + '\n\n' + other);
assert.equal(joinedPair.length, 1);
assert.equal(joinedPair[0].cut, pair.indexOf('؟') + 1);
const divided = pair.replace('؟ ', '؟\n') + '\n\n' + other;
assert.equal(lyricChecks(divided, 23)[0].cut, 0);
assert.equal(cleanLyrics(divided + '\n🍁\n#بیتونه\n؟'), divided);
assert.equal(lyricChecks('My heart is home Your light is home')[0].cut, 16);
assert.deepEqual(lyricChecks('One two three? Four five six\nSeven eight nine. Ten eleven twelve').map(i => i.cut), [14,17]);
for (const [lang, verse] of Object.entries({
    ps:'سپوږمۍ پر غرونو ځلېږي\nباد د ګلونو وږمې راوړي', fa_af:'باران به کوچه آمد\nگل در بهار خندید',
    fa:'باد از کنار باغ گذشت\nدل به هوای تو نشست', fa_ir:'ماه از کوه می‌آید\nنور روی آب می‌رقصد',
    ur:'رات بھر چاند چمکا\nصبح کو پھول کھلے', ar:'يا نَسيمَ الصباح\nعُد إلى دارنا',
    hi:'चाँद नदी में सोया\nसुबह का पंछी गाया', en:'I hear the river calling\nThe stars are slowly falling',
    de:'Der Mond steht überm Wald\nEin leises Lied erklingt', es:'La noche canta suave\nEl río lleva tu voz',
    pt:'O mar canta baixinho\nA lua vem dançar', fr:'La lune éclaire la nuit\nLe vent chante tout bas',
    ja:'月が川を照らす\n風が静かに歌う', ko:'강물에 달이 비쳐\n바람이 노래하네',
})) {
    assert.equal(cleanLyrics(verse), verse, lang);
    assert.deepEqual(lyricChecks(verse), [], lang);
}

const omitted = (text, style, seconds) => omittedLines(text, 'ps', style, seconds, {30:30,60:50}, null, limits, tappaLimits, stanzaLimits);
const sample = [10,10,8,10,8,10].map(n=>'دل '.repeat(n)).join('\n');
for (const key of ['modern_ghazal','modern_emotional','modern_chaharpareh']) {
    assert.equal(omitted(sample,key,60),0);
    assert.equal(omitted(sample+'\nدل\nدل',key,60),2);
    assert.equal(omitted(sample,key,180),0);
}

const planets = Array(3).fill(Array(4).fill('Paper planet number six').join('\n')).join('\n\n');
for (const style of ['modern_emotional', 'modern_ghazal', 'modern_chaharpareh']) {
    assert.equal(omitted(planets,style,60),8);
    assert.equal(omitted(planets,style,180),0);
    assert.equal(omittedLines(planets,'ps',style,30,{30:24},null,limits,tappaLimits,stanzaLimits),8);
}
assert.equal(omittedLines(planets,'en','',60,{60:24},null,limits,tappaLimits,stanzaLimits),8);

const socialLine = new RegExp(execFileSync('php', ['-r', "require 'vendor/autoload.php'; echo App\\Services\\LyricsFormatting::ACTION;"], {cwd:root, encoding:'utf8'}), 'iu');
assert.equal(cleanSongLines('@sample: '+verse+'\nRepost please', socialLine), verse);
assert.equal(cleanSongLines(verse+'\nشریک یې کړئ', socialLine), verse);
assert.equal(cleanSongLines(verse+'\nQ', socialLine), verse);
assert.equal(cleanSongLines('Share a quiet morning\nLike a bird', socialLine), 'Share a quiet morning\nLike a bird');
assert.equal(cleanSongLines(verse+'\n\n(One Last Echo)', socialLine), verse+'\n\n(One Last Echo)');

const openPoem = Array(8).fill('د سپینو غرونو لارې').join('\n');
assert.equal(openMusicSeconds(openPoem, 180), 75);
assert.equal(openMusicSeconds(openPoem, 60), 60);
assert.equal(openMusicSeconds('', 180), 0);
