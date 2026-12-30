export function countLyricsCharacters(text, config) {
    return [...withoutLyricsMarks(text, config)].length;
}

const lyricLineBreak = /\r\n|\r(?!\n)|[\n\v\f\u0085\u2028\u2029]/u;
const lyricStanzaBreak = new RegExp('(?:' + lyricLineBreak.source + ')[\\p{Zs}\\t]*(?:' + lyricLineBreak.source + ')', 'u');

const lyricSectionTag = /\[\s*(?:intro|verse|(?:pre[- ]|post[- ])?chorus|bridge|instrumental(?:\s+break)?|interlude|refrain|hook|solo|outro)(?:\s+[\p{Nd}]+)?\s*\]/giu;

function lyricLineWords(line, rule) {
    if (/^[\p{Zs}\t]*\[[^\]]+\][\p{Zs}\t]*$/u.test(line)) return 0;
    const lyrics = line.replace(lyricSectionTag, ' ');
    if (rule) return lyricLineMeasure(lyrics, rule).weight;
    return (lyrics.match(/[\p{L}\p{N}][\p{L}\p{N}\p{M}\u200c\u200d]*(?:['’][\p{L}\p{N}][\p{L}\p{N}\p{M}\u200c\u200d]*)*/gu) || []).length;
}

// Match SongShape's estimate on the original words, before singing marks.
// Strip non-sung tokens without fusing the words on either side of an emoji.
const socialTokens = /(?:https?:\/\/|www\.)[^\s<>"“”]+|(?:[\p{L}\p{N}-]+\.)+(?:com|org|net|io|me|co|app|edu|gov|info|de|fr|uk|pk|af)(?![\p{L}\p{N}])(?:\/[^\s<>"“”]*)?|[#＃][\p{L}\p{M}\p{N}_\u200c]+|[@＠][\p{L}\p{M}\p{N}_\u200c]+(?:[.-][\p{L}\p{M}\p{N}_]+)*|[#*0-9]\ufe0f?\u20e3|[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\ufe0e\ufe0f]+/giu;
function stripSocial(line) {
    return line.replace(/(?!\u200c)[\p{Cf}\p{Cc}\u034f]/gu, c => c === '\t' ? c : '')
        .replace(socialTokens, (token, index, source) => {
            const punctuation = token.match(/[.,!?;:،؛؟۔。！？，)）》]+$/u)?.[0];
            if (punctuation) return punctuation;
            return index && /[\p{L}\p{M}\p{N}]$/u.test(source.slice(0, index))
                && /^[\p{L}\p{N}]/u.test(source.slice(index + token.length)) ? ' ' : '';
        });
}

export function cleanLyrics(text) {
    const quotes = {'"':'"', "'":"'", '“':'”', '‘':'’', '«':'»', '„':'“', '「':'」', '『':'』'};
    const outer = text.trim();
    const end = quotes[outer[0]];
    if (end && outer.endsWith(end) && !outer.slice(1, -1).includes(end)) text = outer.slice(1, -1);

    const lines = [];
    for (const raw of text.split(lyricLineBreak)) {
        const plain = raw.replace(/^\s*(?:[~\x60]{3,})[a-z]*\s*$/iu, '').replace(/\x60+/gu, '');
        let line = stripSocial(plain.replace(/^\s*#{2,}\s*/u, ''));
        line = line.replace(/^\s*(?:(?:[*_]{2,}|#{2,}|>+|[•●◦▪‣►◆])\s*|[-*+–—]\s+|(?:\(\p{Nd}+\)|\p{Nd}+[.)、:۔])\s+)+/u, '');
        line = line.replace(/(?:\*\*|__|##)+\s*$/u, '').trimEnd();
        if (!/[\p{L}\p{M}\p{N}]/u.test(line)) {
            if (!raw.trim() && lines.length && lines.at(-1)) lines.push('');
            continue;
        }
        lines.push(line);
    }
    return lines.join('\n');
}

// Apply only in the song editor. Narration uses the original paste cleaner.
export function cleanSongLines(value, action) {
    const lines = cleanLyrics(value.replace(/^[^\S\r\n]*[@＠][^:：\s]{1,64}[:：][^\S\r\n]*/gmu, '')).split('\n').filter(raw => {
        const line = raw.trim();
        if (!line || line.startsWith('[')) return true;
        const words = line.replace(/^[\p{P}\s]+|[\p{P}\s]+$/gu, '').replace(/[\s\u200c]+/gu, ' ');
        const parts = words.split(/\s*[,،|&+]\s*|\s+(?:and|و|او)\s+/iu);
        return !action.test(words) && !parts.every(part => action.test(part)) && !/^(?:[\p{L}\p{N}]+_[\p{L}\p{N}_]+|[a-zA-Z]{2,}\d{3,})$/u.test(line);
    });
    const body = lines.filter(line => line.trim());
    if (body.length >= 5 && !body.some(line => /^\s*\[[^\]]+\]\s*$/u.test(line))) {
        const singles = body.filter(line => /^\p{L}\p{M}*$/u.test(line.trim()));
        if (body.length % 2 && singles.length === 1 && !/^[AIa]$/.test(singles[0].trim())) lines.splice(lines.indexOf(singles[0]), 1);
    }
    const result = lines.join('\n').replace(/^\n+|\n+$/g, '');
    const [heading, ...groups] = result.split(/\n{2,}/);
    const size = heading.trim().split(/\s+/u).length;
    const count = groups[0]?.split('\n').length;
    const first = [...(groups[0] || '').split('\n')[0].trim()].length;
    const similar = Math.abs([...heading.trim()].length - first) <= first / 4;
    const repeated = groups.some(group => group.includes(heading.trim()));
    const stanzas = groups.length > 2 && /^\(.*\)$/u.test(groups.at(-1)) && repeated ? groups.slice(0, -1) : groups;
    if (!heading.includes('\n') && groups.length >= 2 && count >= 2 && stanzas.every(group => group.split('\n').length === count)
        && !/^\s*\[[^\]]+\]\s*$/mu.test(result) && (size <= 3 || (size <= 6 && (repeated || !similar) && !/[.!?؟۔]$/u.test(heading.trim())))) {
        return groups.join('\n\n');
    }
    return result;
}

// A single balanced boundary is useful even if every couplet was pasted as one line.
function middleCut(line, usual, count) {
    const words = [...line.matchAll(/[\p{L}\p{N}][\p{L}\p{M}\p{N}\u200c]*/gu)];
    if (words.length < 6) return null;
    const size = letterCount(line);
    // In a regular poem a short repeated hook is usually intentional.
    if (count > 3 && size < 1.45 * usual && (words.length < 10 || size < 35)) return null;
    // A paragraph or a parenthetical production note is not a pair of verses.
    if ((count > 2 && size > 2.6 * usual) || /[():：]/u.test(line)) return null;
    if (words.length > 20) return null;
    const ends = [], stops = [];
    for (let i = 3; i <= words.length - 3; i++) {
        const gap = line.slice(words[i-1].index + words[i-1][0].length, words[i].index);
        const cut = words[i].index - (gap.match(/\s*$/u)[0].length);
        const left = letterCount(line.slice(0, cut));
        if (Math.min(left, size - left) < size * .38) continue;
        const repeated = words[i-1][0] === words.at(-1)[0] && words[i-2][0] === words.at(-2)[0];
        const echo = line.slice(0, cut).replace(/[\p{P}\s]/gu, '') === line.slice(cut).replace(/[\p{P}\s]/gu, '');
        if (echo && count > 2) continue;
        if (repeated) ends.push(cut);
        if (/^[?؟？.۔。]\s*$/u.test(gap) && !/^(?:dr|mr|mrs|ms|prof|st)$/iu.test(words[i-1][0])) stops.push(cut);
    }
    if (ends.length === 1) return {cut:ends[0], reason:'repeat'};
    if (stops.length === 1 && (line.match(/[?؟？.۔。]/gu) || []).length <= 2) return {cut:stops[0], reason:'middle'};
    return null;
}

// Match instructions in the original text. All offsets refer to the textarea, not normalized text.
const voiceCue = /\b(?:female|male|solo|duet|powerful|soft|pashto|dari|english|urdu|persian)\s+(?:singer|vocals?|voice|singing)\b|(?:ښځینه|نارینه|ښځينه|نارينه)\s+(?:غږ|سندرغاړ)|(?:صدای|آواز|خواننده)\s*(?:زن|مرد)|(?:خاتون|مردانہ|زنانہ|عورت|مرد)\s*(?:کی )?آواز|صوت\s*(?:نسائي|رجالي|أنثوي|ذكوري)|(?:महिला|पुरुष)\s+(?:की )?(?:आवाज़?|गाय)|(?:voz|vocal)\s+(?:femenina|feminina|masculina|masculino)|voix\s+(?:féminine|masculine)|(?:frauen|männer)stimme|(?:weibliche|männliche) stimme|(?:女性|男性)(?:の声|ボーカル|歌手)|(?:여성|남성|여자|남자)\s*(?:보컬|목소리)/iu;
const soundCues = [
    voiceCue,
    /\b(?:studio quality|studio recording|production quality|professional (?:studio|mix|production)|mastering|\d{2,3}\s*bpm)\b|سټوډیو|استودیو|اسٹوڈیو|استوديو|स्टूडियो|calidad de estudio|qualidade de estúdio|qualité studio|studioqualität|スタジオ|스튜디오/iu,
    /\b(?:folk music|traditional|acoustic|orchestral|instrumental|background music|synths?|percussion|melody|guitars?|piano|rubab|tabla|harmonium|drums?|bass|violin)\b|موسیقي|موسیقی|موسيقى|آهنگ سنتی|संगीत|música|musique|musik|音楽|음악/iu,
    /\b(?:rhythm|tempo|beat|attan|no (?:male|female) vocals?|vocals? only|voice only)\b|ریتم|اتڼ|إيقاع|تال|लय|ritmo|rythme|rhythmus|リズム|리듬/iu,
];
const explicitSound = /^(?:sound|music|vocal|voice|style|genre|instruments?|tempo|موسیقي|موسیقی|غږ|صدا|آواز|صوت|موسيقى|संगीत|música|musique|musik|音楽|음악)\s*[:：]/iu;
function soundPrefix(line) {
    if (line.startsWith('[')) return '';
    // Keep the actual lyric even when the period touches its first letter.
    let end = 0;
    for (const part of line.matchAll(/[^.!?۔。！？]+[.!?۔。！？]*/gu)) {
        if (part.index !== end) break;
        const phrase = part[0].trim();
        const hits = soundCues.filter(pattern => pattern.test(phrase)).length;
        const labelled = explicitSound.test(phrase);
        const voice = voiceCue.test(phrase);
        if (!(labelled && hits || voice && (hits >= 2 || /^(?:pashto |dari |urdu )?(?:male|female) (?:vocal|voice|singer)s?\s*(?:[,،:]|[.!]?$)/iu.test(phrase))
            || hits >= 3 || end && hits && (voice || soundCues[1].test(phrase)))) break;
        end = part.index + part[0].length;
    }
    return line.slice(0, end).trimEnd();
}

const letterCount = value => (value.match(/[\p{L}\p{N}]/gu) || []).length;
function lyricRows(text) {
    const rows = [];
    for (const match of text.matchAll(/[^\r\n\v\f\u0085\u2028\u2029]+/gu)) {
        const value = match[0].trim();
        if (!value || /^\[[^\]]+\]$/u.test(value) || !letterCount(value)) continue;
        const start = match.index + match[0].indexOf(value);
        rows.push({start, value, size: letterCount(value)});
    }
    return rows;
}

function sentenceCut(line) {
    // Several sentences of prose do not identify one safe verse boundary.
    if (line.split(/\s+/u).length > 32 && (line.match(/[.۔]/gu) || []).length > 1) return 0;
    const cuts = [...line.matchAll(/(\p{L}[\p{L}\p{M}]*[.۔])(?=\p{L})/gu)]
        .filter(m => !/(?:https?:|www\.|@)/iu.test(line)
            && !/^[A-Z]\.$/u.test(m[0])
            && !/^(?:mr|mrs|ms|dr|prof|sr|jr|st|vs)\.$/iu.test(m[0])
            && !/^(?:com|org|net|io|co|de|fr|es|uk|app|mp3)\b/iu.test(line.slice(m.index + m[0].length)));
    return cuts.length ? cuts[0].index + cuts[0][0].length : 0;
}

// A recurring ending can run straight into the next word. Never split just at the median.
function endingCut(line, endings, usual, count) {
    const cuts = new Set();
    for (const [ending, occurrences] of endings) {
        if (occurrences < 2 || occurrences < Math.ceil(count / 3)) continue;
        let from = 0;
        for (let i; (i = line.indexOf(ending, from)) >= 0;) {
            from = i + ending.length;
            if (i && /[\p{L}\p{M}]/u.test(line[i-1])) continue;
            const left = letterCount(line.slice(0, from)), right = letterCount(line.slice(from));
            if (Math.min(left, right) < usual * .62 || Math.max(left, right) > usual * 1.45) continue;
            const same = line.replace(/[\s\p{P}]+$/u, '').endsWith(ending);
            if (!same && (letterCount(ending) < 4 || occurrences < 3)) continue;
            if (same && occurrences < 3 && letterCount(ending) < 4) continue;
            cuts.add(from);
        }
    }
    return cuts.size === 1 ? [...cuts][0] : 0;
}

function separate({value, cut}) {
    return value.slice(0, cut) + '\n' + value.slice(cut).trimStart();
}

export function lyricChecks(text, splitSize = 0) {
    const rows = lyricRows(text);
    const sounds = [], joins = [], endings = new Map();
    for (const row of rows) {
        const prefix = soundPrefix(row.value);
        if (prefix) sounds.push({kind:'sound', start:row.start, value:prefix});
        const ending = row.value.match(/([\p{L}\p{M}]+)[\s\p{P}]*$/u)?.[1];
        if (ending && letterCount(ending) >= 2) endings.set(ending, (endings.get(ending) || 0) + 1);
    }
    const sizes = rows.map(row => row.size).sort((a,b) => a-b);
    const usual = sizes[Math.floor((sizes.length - 1) / 2)] || 0;
    // Several short, consistently paired lines are evidence even without an outlier.
    const paired = rows.length > 3 && rows.every(row => middleCut(row.value, usual, 2));
    const regular = sizes.filter(size => Math.abs(size - usual) <= .22 * usual).length;
    for (const row of rows) {
        if (sounds.some(s => s.start === row.start) || /\[[^\]]+\]/u.test(row.value)) continue;
        const middle = middleCut(row.value, usual, paired ? 2 : rows.length);
        if (middle) {
            joins.push({kind:'join', start:row.start, value:row.value, ...middle});
            continue;
        }
        const stop = row.size > usual * 2.6 ? 0 : sentenceCut(row.value);
        const long = usual >= 7 && sizes.length >= 4 && row.size >= 1.6 * usual;
        const ending = !stop && usual && row.size >= 1.35 * usual && sizes.length >= 4
            ? endingCut(row.value, endings, usual, sizes.length) : 0;
        const outlier = long && regular >= (sizes.length - 1) * .9 && usual <= 65 && row.size <= usual * 2.4
            && row.size > sizes.at(-2) * 1.25 && (sizes.length % 2 || regular === sizes.length - 1)
            && !rows.some(other => other !== row && other.value === row.value);
        const double = splitSize && row.size >= 1.6 * splitSize && row.size <= 2.4 * splitSize;
        if (stop || ending || outlier || double) joins.push({kind:'join', start:row.start, value:row.value, cut:stop || ending, reason:stop ? 'stop' : ending ? 'ending' : 'length'});
    }
    return [...sounds, ...joins];
}

// Full songs use the existing syllable-aware cap. Short clips budget whole units,
// including a standalone labelled chorus, as in SongShape::social.
export function ghazalOmission(text, language, style, seconds, limits, guides) {
    if (![30, 60, 180].includes(Number(seconds)) || (style === 'fast_ghazal' && Number(seconds) !== 180)) return null;
    const persianClip = language === 'fa_ir' && Number(seconds) !== 180 && style === 'persian_ghazal';
    const cap = ghazalFit(text, language === 'fa_ir' && !style ? 'fa' : language, style, limits);
    const full = Number(seconds) === 180 || style === 'modern_ghazal';
    if ((cap === null && !persianClip) || (full && language === 'fa_ir')) return null;
    if (full) {
        if (!cap) return null;
        const lines = ghazalLines(text);
        return {sung:cap, left:Math.floor(lines.length / 2) - cap};
    }
    const sections = [[], [], []];
    let section = 0;
    for (const line of withoutHeading(text).split(lyricLineBreak).map(s => s.trim())) {
        if (!line || /^\[.*\]$/.test(line)) {
            section = sections[1].length ? 2 : Number(/^\[(chorus|hook|refrain)(\s+\d+)?\]$/i.test(line));
        } else sections[section].push(line);
    }
    let used = 0, sung = 0, total = 0;
    for (const lines of sections) {
        for (let i = 0; i < lines.length; i += 2) {
            const pair = lines.slice(i, i + 2);
            const first = used === 0;
            used += countLyricsWords(pair.join(' '));
            if (pair.length !== 2) continue;
            total++;
            if (first || used <= guides[seconds]) sung++;
        }
    }
    return total > sung ? {sung, left:total - sung} : null;
}

// Long Ghazals skip the song builder's section names. Short clips skip every bracketed label.
function ghazalLines(text) {
    const section = /^\[(?:closing|intro|verse|chorus|refrain|hook|pre-chorus|bridge|instrumental(?: break)?|outro)(?:\s+\d+)?\]$/iu;
    return withoutHeading(text).split(lyricLineBreak).map(line => line.trim()).filter(line => line && !section.test(line));
}

export function openMusicSeconds(text, maximum, qawwali = false) {
    const lines = ghazalLines(text);
    if (!lines.length) return 0;
    const words = lines.join(' ').match(/[\p{L}\p{N}][\p{L}\p{M}\p{N}\u200c]*/gu)?.length || 0;
    if (qawwali) return Math.min(300, 30 + Math.ceil(words / 0.8));
    return Math.min(Number(maximum), Math.max(30, 5 * Math.ceil((10 + 1.5 * words + 2 * lines.length) / 5)));
}

export function ghazalFit(text, language, style, limits) {
    if (language === 'ps' && (!style || style === 'modern_ghazal')) return null;
    const slow = {ps: 'slow_ghazal', fa_af: 'dari_ghazal', fa: 'dari_ghazal', ur: 'ghazal'}[language];
    const fastLimit = style === 'fast_ghazal' || (language === 'ps' && style === 'modern_ghazal');
    if (!slow || (style && style !== slow && !fastLimit)) return null;
    const lines = ghazalLines(text);
    if (lines.length < 4) return null;
    if (!style) {
        const endings = lines.filter((_, i) => !i || i % 2).map(line => line.replace(/[يى]/gu, 'ی')
            .replace(/ك/gu, 'ک').replace(/[\p{M}\p{Cf}ـ]/gu, '').toLowerCase().match(/[\p{L}\p{N}]+/gu)?.pop());
        if (lines.length % 2 || !endings[0] || new Set(endings).size !== 1) return null;
    }
    const words = lines.join(' ').replace(/[\p{M}ـ]/gu, '').match(/[\p{L}\p{N}]+/gu) || [];
    const syllables = words.reduce((n, word) => n + Math.max(Math.ceil([...word].length / 3),
        (word.match(/[اآویيېۍئهےؤaeiou]+/giu) || []).length), 0);
    const limit = Math.max(2, limits[fastLimit ? 'fast' : 'slow'] - Number(syllables > 16 * lines.length));
    return Math.floor(lines.length / 2) > limit ? limit : 0;
}

function tappaMeter(line) {
    const plain = line.replace(/[\p{M}ـ]/gu, '');
    const n = Math.max((plain.match(/\p{L}+/gu) || []).length,
        (plain.match(/[اآویيېۍئهےؤaeiou]+/giu) || []).length,
        Math.ceil((plain.match(/\p{L}/gu) || []).length / 2));
    return n >= 6 && n <= 10 ? 1 : n >= 11 && n <= 16 ? 2 : 0;
}

function withoutHeading(text) {
    const [first, ...rest] = text.trimStart().split(lyricLineBreak);
    const title = first.trim();
    if (!title || title.startsWith('[') || title.split(/\s+/u).length > 3) return text;
    const body = rest.map(line => line.trim()).filter(line => line && !/^\[.*\]$/.test(line));
    if (body.length < 2) return text;
    const known = /^(ټپې|ټپه|غزل|نظم|تپې|ټپي|tappa|ghazal|nazm)$/iu.test(title.replace(/[\p{M}\p{P}ـ]/gu, ''));
    const letters = line => (line.match(/\p{L}/gu) || []).length;
    const firstMeter = tappaMeter(body[0]);
    const paired = body.length % 2 === 0 && !(tappaMeter(title) === 1 && firstMeter === 2)
        && ((firstMeter === 1 && tappaMeter(body[1]) === 2 && tappaMeter(title) !== 1)
            || 2 * letters(title) <= Math.min(letters(body[0]), letters(body[1])));
    return known || !rest[0].trim() || rest[0].trimStart().startsWith('[') || paired ? rest.join('\n') : text;
}

export function chaharparehFit(text, language, style, duration, limits) {
    if (language === 'ps' && style === 'modern_chaharpareh') return null;
    if (!['ps', 'fa_af', 'fa', 'ur'].includes(language) || !['chaharpareh', 'modern_chaharpareh'].includes(style)) return null;
    const capacity = limits['chaharpareh_' + duration] - Number(Number(duration) === 180);
    let complete = 0, lines = 0, total = 0;
    for (const line of withoutHeading(text).split(lyricLineBreak).map(line => line.trim())) {
        if (!line || /^\[.+\]$/.test(line)) {
            lines = 0;
        } else {
            total++;
            if (++lines % 4 === 0) complete++;
        }
    }
    if (!complete) return 'required';
    return total > 4 * Math.min(complete, capacity) ? 'omitted' : 'all';
}

export function tappaFit(text, language, style, duration, limits) {
    if (language !== 'ps' || (style && !['tappa', 'modern_tappa'].includes(style))) return null;
    text = withoutHeading(text);
    const groups = [[]];
    for (const line of text.split(lyricLineBreak).map(line => line.trim())) {
        if (!line || /^\[.*\]$/.test(line)) groups.push([]);
        else groups.at(-1).push(tappaMeter(line));
    }
    if (!style && (/^[^\S\r\n]*\[[^\]\r\n]+\][^\S\r\n]*$/mu.test(text) || groups.some(g => g.length && g.length !== 2) || ghazalFit(text, language, '', {slow: 3}) !== null)) return null;
    const lines = groups.flat().length;
    const pairs = groups.reduce((n, group) => n + group.filter((m, i) => m === 2 && group[i - 1] === 1).length, 0);
    if (!pairs) return null;
    const limit = limits[duration === '180' ? (style || 'modern_tappa') : 'tappa_' + duration];
    return lines > 2 * Math.min(pairs, limit) ? Math.min(pairs, limit) : 0;
}

export function omissionWarning(forms, label, seconds, count, locale, formatNumber = String) {
    const plural = new Intl.PluralRules(locale).select(count);
    // Pashto uses a different case after the preposition than on the length card.
    const duration = seconds > 60 && seconds % 60 === 0
        ? forms.minutes?.replace(':time', formatNumber(seconds / 60))
        : forms.seconds?.replace(':time', formatNumber(seconds));
    return (forms[plural] || forms.other).replace(':length', duration || label)
        .replace(':count', formatNumber(count));
}

// Use the entered lines, without section labels or pronunciation marks added later.
export function omittedLines(text, language, style, seconds, guides, rule, limits, tappa, stanzas) {
    if (Number(seconds) >= 240 && guides[seconds]) {
        let used = 0, left = 0;
        for (const stanza of text.split(/\n[^\S\n]*\n(?:[^\S\n]*\n)*/u)) {
            used += (stanza.match(/\S+/gu) || []).length;
            if (used > guides[seconds]) left += stanza.split(lyricLineBreak).filter(line => line.trim() && !/^\s*\[.*\]\s*$/.test(line)).length;
        }
        return left;
    }
    const groups = [[]];
    for (const raw of withoutHeading(text).split(lyricLineBreak)) {
        const line = stripSocial(raw).trim();
        if (!line || /^\[.*\]$/.test(line)) groups.push([]);
        else groups.at(-1).push(line);
    }
    const blocks = groups.filter(g => g.length);
    const lines = blocks.flat();
    if (!lines.length) return 0;
    if (chaharparehFit(text, language, style, seconds, stanzas) !== null) {
        const count = blocks.reduce((n, group) => n + Math.floor(group.length / 4), 0);
        return lines.length - 4 * Math.min(count, stanzas['chaharpareh_' + seconds] - Number(+seconds === 180));
    }
    const ps = language === 'ps';
    const ghazal = ghazalFit(text, language, style, limits);
    const automaticGhazal = ps && !style && ghazalFit(text, 'ps', 'slow_ghazal', limits) !== null
        && ghazalFit(text, 'fa', '', limits) !== null;
    const longAuto = ps && !style && +seconds === 60 && lines.length > 6;
    const pairs = automaticGhazal || longAuto ? null : tappaFit(text, language, style, String(seconds), tappa);
    if (pairs !== null) return pairs ? lines.length - 2 * pairs : 0;
    if (+seconds === 180) return ghazal ? lines.length - ghazal * 2 : 0;
    const chorus = ps && !longAuto && (['modern_emotional','modern_chaharpareh','modern_ghazal'].includes(style)
        || (!style && (automaticGhazal || blocks.every(b => b.length === 2)
            || !/وطن|هېواد|هیواد|افغانستان|بیرغ|غم|اوښکې|بېلتون|جدایي|پردیسي|مسافر|مینه|مينه|عشق|جانان|زړګیه/u.test(text))));
    const weight = group => group.reduce((n, line) => n + lyricLineWords(line, rule), 0);
    const limit = guides[seconds] * (rule?.word_weight || 1);
    let reserve = 0;
    if (ps && !chorus && +seconds === 60 && !/^\s*\[.*\]/mu.test(text)) {
        reserve = weight(lines.slice(0, 2));
    }
    const whole = lyricStanzaBreak.test(withoutHeading(text).trim())
        && blocks.some(block => block.length >= 3) && (chorus || (!ps && ghazal === null));
    let used = 0, count = 0;
    for (const block of blocks) {
        const start = count;
        const size = ps && !chorus && blocks.length > 1 ? block.length : (block.length % 2 ? (blocks.length > 1 ? block.length : 1) : 2);
        for (let i = 0; i < block.length; i += size) {
            const part = block.slice(i, i + size);
            const next = used + weight(part);
            const strict = (chorus && +seconds === 60) || (!ps && (ghazal !== null || (blocks.length > 1 && block.length === 2)));
            const fresh = chorus && +seconds === 60 && count + part.length === 6 && weight(part) <= weight(lines.slice(0, 2));
            if (!fresh && count && ((chorus && +seconds === 60 && count + part.length > 6)
                || (next > limit && (strict || used + weight([part[0]]) > limit - reserve)))) return lines.length - (whole && start ? start : count);
            used = next;
            count += part.length;
        }
    }
    return 0;
}

export function countLyricsWords(text) {
    return text.split(lyricLineBreak).reduce((total, line) => total + lyricLineWords(line), 0);
}

function lyricLineMeasure(lyrics, rule) {
    let units = 0;
    let latin = 0;
    for (const token of lyrics.matchAll(new RegExp(rule.pattern, 'gu'))) {
        if (token[1]) latin++;
        else units++;
    }
    return {units, latin, weight: units * rule.unit_weight + latin * rule.word_weight};
}

// Prefer complete pairs from the opening and hook, then the ending. Keep source order.
export function fitWrittenLyrics(text, seconds, limit, rule) {
    const maxLines = {30: 4, 60: 8, 180: 40}[seconds];
    const lines = text.split(lyricLineBreak).map(line => line.trim()).filter(Boolean);
    const pairs = [];
    let hook = false;
    let pair;
    for (const line of lines) {
        if (/^\[.+\]$/.test(line)) {
            hook = /^\[(chorus|hook|refrain)/i.test(line);
            pair = null;
            continue;
        }
        if (!pair || pair.lines.length === 2) {
            pair = {lines: [], hook};
            pairs.push(pair);
        }
        pair.lines.push(line);
    }
    const fits = rows => rows.length <= maxLines && measureLyrics(rows.join('\n'), rule).words <= limit;
    if (fits(pairs.flatMap(p => p.lines))) return text;
    const chosen = new Set();
    const seen = new Set();
    for (const candidate of [pairs[0], pairs.find(p => p.hook), pairs.at(-1), ...pairs]) {
        if (!candidate || seen.has(candidate.lines.join('\n'))) continue;
        const rows = [...chosen, candidate].flatMap(p => p.lines);
        if (!fits(rows)) continue;
        chosen.add(candidate);
        seen.add(candidate.lines.join('\n'));
    }
    if (!chosen.size) {
        // A very small Admin limit may only leave room for individual lines.
        const result = [];
        for (const line of pairs.flatMap(p => p.lines)) {
            if (fits([...result, line])) result.push(line);
        }
        return result.join('\n');
    }
    return pairs.filter(p => chosen.has(p)).flatMap(p => p.lines).join('\n');
}

export function measureLyrics(text, rule) {
    if (!rule) return {words: countLyricsWords(text)};
    let units = 0;
    let latin = 0;
    for (const line of text.split(lyricLineBreak)) {
        if (/^[\p{Zs}\t]*\[[^\]]+\][\p{Zs}\t]*$/u.test(line)) continue;
        const lyrics = line.replace(lyricSectionTag, ' ');
        const count = lyricLineMeasure(lyrics, rule);
        units += count.units;
        latin += count.latin;
    }
    return {units, latin, words: Math.ceil(units * rule.unit_weight / rule.word_weight) + latin};
}

export function fittingLyricLines(text, limit, rule) {
    limit *= rule?.word_weight ?? 1;
    let words = 0;
    let lines = 0;
    for (const stanza of text.split(lyricStanzaBreak)) {
        const counts = stanza.split(lyricLineBreak).map(line => lyricLineWords(line, rule)).filter(Boolean);
        const count = counts.reduce((total, words) => total + words, 0);
        if (words + count > limit) return lines || fittingLines(stanza, limit, rule);
        words += count;
        lines += counts.length;
    }
    return lines;
}

function fittingLines(text, limit, rule) {
    let words = 0;
    let lines = 0;
    for (const line of text.split(lyricLineBreak)) {
        const count = lyricLineWords(line, rule);
        if (count === 0) continue;
        if (lines > 0 && words + count > limit) break;
        words += count;
        lines++;
    }
    return lines;
}

function withoutLyricsMarks(text, config) {
    return text.replace(new RegExp(`[${config.ignoredCharacterRanges}]`, 'gu'), '');
}

export function detectLyricsScript(text, config, selected = null) {
    const letters = withoutLyricsMarks(text, config).match(/\p{L}/gu) || [];
    if (letters.length < config.minimumLetters) return null;
    for (const [script, expression] of [
        ['latin', /\p{Script=Latin}/u], ['arabic', /\p{Script=Arabic}/u], ['devanagari', /\p{Script=Devanagari}/u],
        ['japanese', /[\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Han}]/u], ['hangul', /\p{Script=Hangul}/u],
    ]) {
        if (script === 'japanese' && selected !== 'ja' && !letters.some(letter => /[\p{Script=Hiragana}\p{Script=Katakana}]/u.test(letter))) continue;
        if (letters.filter(letter => expression.test(letter)).length / letters.length > config.dominance) {
            return {script, label: config.labels[script]};
        }
    }
    return null;
}

export function isMismatch(detected, selected, config) {
    const expected = config.languageScripts[selected];
    return !!detected && !!expected && detected.script !== expected;
}

export function detectLyricsLanguage(text, config, selected) {
    const detected = detectLyricsScript(text, config, selected);
    if (!detected) return null;
    if (detected.script !== 'arabic') return { ...detected, language: { latin:'latin', devanagari:'hi', japanese:'ja', hangul:'ko' }[detected.script] };
    const marker = code => new RegExp('[' + config.languageMarkers[code] + ']', 'u').test(text);
    const ps = marker('ps'), ur = marker('ur');
    if (ps && ur) return null;
    const language = ps ? 'ps' : ur ? 'ur' : marker('fa') ? 'fa' : marker('ar') ? 'ar' : null;
    return language ? { ...detected, language } : null;
}

export function looksLikeIdea(text) {
    const line = text.trim().replace(/[\u0640\u064b-\u065f\u0670]/gu, '');
    if (!line || line.length > 180 || line.split(lyricLineBreak).length > 1) return false;
    return [
        /^(?:(?:please|can you|could you)\s+)?(?:make|create|write|compose)\b.{0,55}\b(?:song|lyrics|poem)\b/iu,
        /(?:سندره|شعر|ترانه).{0,35}(?:جوړه? کړ[هئ]|ولیک[هئ])|(?:آهنگ|اهنگ|ترانه|شعر).{0,40}(?:بساز|بنویس)|(?:گانا|گیت|نظم).{0,40}(?:بنا(?:ؤ|ئیں| دو)|لکھ(?:و|یں| دو))|(?:اكتب|ألف|اصنع|اعمل).{0,25}(?:أغنية|اغنية|قصيدة)/u,
        /(?:गाना|गीत|कविता).{0,35}(?:बनाओ|लिखो|लिखें|बनाइए)|(?:歌|曲|歌詞).{0,25}(?:作って|書いて)|(?:노래|가사).{0,25}(?:만들어|써 줘|써줘)/u,
        /^(?:escribe|escreva|haz|crea|crie|écris|écrivez|compose|schreib[e]?|mach[e]?)\b.{0,35}\b(?:canción|canção|música|letra|chanson|poème|lied|song|gedicht)\b/iu,
    ].some(pattern => pattern.test(line));
}

export function looksLikePoem(text) {
    return text.split(lyricLineBreak).filter(line => line.trim()).length >= 4;
}

export function detectOccasion(text, words) {
    const normalized = text.replace(/[\u0640\u064b-\u065f\u0670]/gu, '');
    return Object.entries(words).find(([, pattern]) => new RegExp('(?<![\\p{L}\\p{M}])(?:' + pattern + ')(?![\\p{L}\\p{M}])', 'iu').test(normalized))?.[0] || null;
}

function initCreateV2(root) {
    const preview = root.hasAttribute('data-new-steps');
    const omissionForms = preview ? JSON.parse(root.querySelector('#steps-top').dataset.copy).omission : null;
    let steps;
    const config = JSON.parse(root.dataset.detector);
    const labels = JSON.parse(root.dataset.labels);
    const styles = JSON.parse(root.dataset.styles);
    const languages = JSON.parse(root.dataset.languages);
    const costs = JSON.parse(root.dataset.lengthCosts);
    let quoteReady = false, quoteRefreshing = false;
    const form = root.querySelector('#create-v2-song-form');
    const wizard = root.querySelector('#create-v2-wizard');
    const bed = root.querySelector('#create-v2-bed');
    const lyrics = root.querySelector('#create-v2-lyrics');
    const style = root.querySelector('#create-v2-style');
    const direction = root.querySelector('#create-v2-direction');
    const submit = root.querySelector('#create-v2-song-submit');
    const search = root.querySelector('#create-v2-language-search');
    const draftKey = root.dataset.draftKey;
    const bedSubmitText = root.querySelector('#create-v2-bed-submit').textContent;
    const errorStep = Number(root.dataset.errorStep);
    const oldFields = JSON.parse(root.dataset.oldFields);
    const writerEnabled = root.dataset.writerEnabled === '1';
    const writerTimeouts = JSON.parse(root.dataset.lyricsTimeouts);
    const writerTimeoutMargin = Number(root.dataset.lyricsTimeoutMargin);
    const writerText = JSON.parse(root.dataset.writerText || '{}');
    const topic = root.querySelector('#create-v2-topic');
    const smart = JSON.parse(root.dataset.smart || '{}');
    const occasionWords = JSON.parse(root.dataset.occasionWords || '{}');
    const occasionDirections = JSON.parse(root.dataset.occasionDirections || '{}');
    const keptLyrics = new Set();
    let keptIdea = null;
    const startTarget = root.querySelector('[data-start-target]');
    let editingLanguage = false;
    let writing = false;
    let lyricsTab = 'have';
    let written = false;
    const fields = ['lyrics', 'title', 'creative_direction', 'submission_token', 'occasion', 'writer_link'];
    const languageInputs = [...wizard.querySelectorAll('input[name="language"]')];
    const lengthInputs = [...wizard.querySelectorAll('input[name="song_length"]')];
    const selectedLanguage = () => wizard.querySelector('[name="language"]:checked')?.value || 'en';
    const selectedLength = () => wizard.querySelector('[name="song_length"]:checked')?.value || (selectedLanguage() === 'ps' ? '30' : '60');
    const selectedVoiceInput = () => wizard.querySelector('[name="voice"]:checked');
    const selectedVoice = () => selectedVoiceInput()?.value || 'no_preference';
    const threeMinuteLanguages = JSON.parse(root.dataset.threeMinuteLanguages || JSON.stringify(Object.keys(languages)));
    const languageSupport = JSON.parse(root.dataset.languageSupport);
    const wordLimits = JSON.parse(root.dataset.wordLimits);
    const wordLengths = JSON.parse(root.dataset.wordLengthLabels);
    const chooseLongerLabels = JSON.parse(root.dataset.chooseLongerLabels);
    if (root.dataset.four) {
        wordLimits[240] = 300;
        wordLengths[240] = chooseLongerLabels[240] = root.dataset.four;
    }
    if (root.dataset.five) {
        wordLimits[300] = Number(root.dataset.fiveLimit);
        wordLengths[300] = chooseLongerLabels[300] = root.dataset.five;
    }
    const wordFit = root.querySelector('#create-v2-word-fit');
    const wordWarning = root.querySelector('#create-v2-word-warning');
    const wordWarningText = root.querySelector('#create-v2-word-warning-text');
    const chooseLonger = root.querySelector('#create-v2-choose-longer');
    const lengthRules = JSON.parse(root.dataset.lyricLengthRules || '{}');
    let wordCount = 0;
    let lyricMeasure = null;
    const defaultLength = language => language === 'ps' ? '30' : '60';
    const read = key => { try { return JSON.parse(sessionStorage.getItem(key) || 'null'); } catch { return null; } };
    const write = (key, value) => { try { sessionStorage.setItem(key, JSON.stringify(value)); } catch { /* The form remains usable without storage. */ } };
    let saved = read(draftKey) || (errorStep ? read(draftKey + '.pending') : null) || {};
    // A new song starts with just the requested language. Leave the draft intact until a choice is made.
    let freshSong = !errorStep && oldFields.includes('language') && new URLSearchParams(location.search).get('fresh') === '1';
    if (freshSong) saved = {};
    if (root.dataset.studioReuse === '1' || typeof saved !== 'object' || Array.isArray(saved)) saved = {};
    let lengths = saved.lengths && typeof saved.lengths === 'object' && !Array.isArray(saved.lengths) ? saved.lengths : {};
    // A confirmed duration belongs to the song, even across language edits.
    let chosenLength = preview && saved.steps ? saved.chosenLength || lengths[saved.language] : null;
    function confirmLength() {
        lengths[selectedLanguage()] = selectedLength();
        if (preview) chosenLength = selectedLength();
    }
    const requestedSeconds = new URLSearchParams(location.search).get('seconds');
    if (freshSong && ['30','60','180'].includes(requestedSeconds)
        && (requestedSeconds !== '180' || threeMinuteLanguages.includes(selectedLanguage()))) {
        lengths[selectedLanguage()] = requestedSeconds;
    }
    let currentStep = errorStep || Number(root.dataset.prefillStep) || Math.min(6, Math.max(1, Number(saved.step) || 1));
    let furthestStep = Math.max(currentStep, Math.min(6, Number(saved.furthest) || 1));
    let bedMode = root.dataset.prefillMode === 'bed' ? true : root.dataset.prefillMode === 'song' ? false : errorStep ? (JSON.parse(root.dataset.errorFields).some(key => ['purpose', 'mood', 'description'].includes(key)) || saved.bedMode === true) : saved.bedMode === true;
    let submitting = false;
    const field = name => form.querySelector(`[name="${name}"]`);
    function restoreRadio(name, value) {
        const input = [...wizard.querySelectorAll(`[name="${name}"]`)].find(input => input.value === String(value));
        if (input) input.checked = true;
    }
    const reloadDraft = preview && saved.steps && !errorStep && performance.getEntriesByType('navigation')[0]?.type === 'reload';
    if ((reloadDraft || !oldFields.includes('language')) && languages[saved.language]) restoreRadio('language', saved.language);
    fields.forEach(name => {
        const input = field(name);
        if (input && !oldFields.includes(name) && typeof saved[name] === 'string' && (name !== 'submission_token' || /^[0-9a-f-]{36}$/i.test(saved[name]))) input.value = saved[name];
    });
    if (!oldFields.includes('voice')) {
        const voice = {deep_male: 'male', warm_male: 'male', soft_female: 'female', strong_female: 'female'}[saved.voice] || saved.voice;
        restoreRadio('voice', voice);
    }
    if (!oldFields.includes('song_length') && !oldFields.includes('pashto_mode')) restoreRadio('song_length', chosenLength || lengths[selectedLanguage()] || defaultLength(selectedLanguage()));
    else lengths[selectedLanguage()] = selectedLength();
    if ((reloadDraft || !oldFields.includes('style')) && typeof saved.style === 'string') style.dataset.selected = saved.style;
    if (saved.bed && typeof saved.bed === 'object') {
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => {
            const input = bed.querySelector(`[name="${name}"]`);
            if (!oldFields.includes(name) && typeof saved.bed[name] === 'string') input.value = saved.bed[name];
        });
    }
    if (errorStep && bedMode) {
        // Server-flashed values belong to the active Bed form, not the song controls.
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => {
            const songInput = field(name);
            const input = bed.querySelector(`[name="${name}"]`);
            if (input && oldFields.includes(name) && songInput && name !== 'language') input.value = songInput.value;
        });
    }
    let originalDraft = oldFields.includes('lyrics') ? null : saved.originalDraft;
    let alternateLyrics = oldFields.includes('lyrics') ? null : saved.alternateLyrics;
    let keepFormatting = !oldFields.includes('lyrics') && saved.keepFormatting === true;
    let pasted = oldFields.includes('lyrics') ? null : saved.pasted ?? null;
    function state() {
        const result = {step: currentStep, furthest: furthestStep, language: selectedLanguage(), style: style.value, voice: selectedVoice(), lengths, lyricsTab, keepFormatting, pasted, alternateLyrics, originalDraft, lyricsTopic: topic?.value || '', written, bedMode, bed: {}};
        fields.forEach(name => { if (field(name)) result[name] = field(name).value; });
        ['purpose', 'mood', 'description', 'language', 'title'].forEach(name => { result.bed[name] = bed.querySelector(`[name="${name}"]`).value; });
        if (steps) Object.assign(result, {steps: steps.snapshot(), chosenLength});
        return result;
    }
    lyricsTab = writerEnabled && (oldFields.includes('_writer_idea') || saved.lyricsTab === 'write') ? 'write' : 'have';
    written = saved.written === true && !!lyrics.value.trim() && !oldFields.includes('lyrics');
    if (topic && typeof saved.lyricsTopic === 'string') topic.value = saved.lyricsTopic;
    const persist = () => { if (!submitting && !freshSong) write(draftKey, state()); };
    const screen = root.querySelector('[data-choice-screen]');
    // Keep form data in the draft only. History entries contain a step number, never lyrics.
    const resuming = location.hash === '#resume-create';
    if (resuming && saved.step && !errorStep) {
        history.replaceState(history.state, '', location.pathname);
    }
    document.addEventListener('shrang:save-create', event => {
        if (freshSong) return;
        lengths[selectedLanguage()] = selectedLength();
        persist();
        if (JSON.stringify(read(draftKey)) !== JSON.stringify(state())) event.preventDefault();
    });
    // Draft and server step IDs stay stable. History adds the start cards between language and text.
    const depth = () => !screen.hidden ? 1 : bedMode ? 2 : currentStep === 1 ? 0 : currentStep;
    function recordStep() {
        if (root.hasAttribute('data-return-song')) return;
        const from = history.state?.createStep ?? 0;
        if (depth() < from) {
            history.go(depth() - from);
            return;
        }
        for (let step = from + 1; step <= depth(); step++) {
            history.pushState({createStep: step}, '');
        }
    }
    function showChoices(focus = true) {
        editingLanguage = false;
        if (bedMode) setMode(false);
        screen.hidden = false;
        wizard.querySelectorAll('[data-step]').forEach(panel => panel.hidden = true);
        root.querySelector('#create-v2-step-actions').hidden = true;
        root.querySelector('#create-v2-step-count').textContent = labels.step_count.replace(':step', 2);
        root.querySelectorAll('[data-step-target]').forEach(button => {
            button.classList.remove('is-current');
            button.classList.toggle('is-complete', button.dataset.stepTarget === '1');
            button.removeAttribute('aria-current');
        });
        startTarget.disabled = false;
        startTarget.classList.remove('is-complete');
        startTarget.classList.add('is-current');
        startTarget.setAttribute('aria-current', 'step');
        recordStep();
        if (focus) {
            screen.querySelector('h2').focus({preventScroll: true});
            root.scrollIntoView({block: 'start'});
        }
    }
    history.scrollRestoration = 'manual';
    if (!preview && !root.hasAttribute('data-return-song')) history.replaceState({createStep: 0}, '');
    window.addEventListener('popstate', event => {
        if (preview) return;
        const step = event.state?.createStep;
        if (!Number.isInteger(step) || step === depth()) return;
        if (step === 1) return showChoices();
        if (bedMode) setMode(false);
        go(step || 1);
    });
    startTarget.addEventListener('click', () => showChoices());
    root.querySelector('[data-start-bed]').addEventListener('click', () => screen.querySelector('[data-choice="bed"]').click());
    {
        const key = draftKey.replace(/\.fa-ir$/, '') + '.choice';
        const cards = [...screen.querySelectorAll('[data-choice]')];
        const highlight = tab => cards.forEach(card => card.classList.toggle('preferred', card.dataset.choice === tab));
        try { highlight(localStorage.getItem(key)); } catch { /* Storage is optional. */ }
        cards.forEach(card => card.addEventListener('click', () => {
            if (steps && !steps.applying) return steps.selectWords(card.dataset.choice);
            if (freshSong) {
                // A refresh after the choice should resume the new draft.
                freshSong = false;
                const url = new URL(location.href);
                url.searchParams.delete('fresh');
                history.replaceState(history.state, '', url);
            }
            const tab = card.dataset.choice;
            const changed = lyricsTab !== tab;
            try { localStorage.setItem(key, tab); } catch { /* Storage is optional. */ }
            highlight(tab);
            screen.hidden = true;
            if (tab === 'bed') {
                setMode(true);
                recordStep();
                bed.querySelector('select').focus();
                return;
            }
            if (changed) {
                const restored = alternateLyrics;
                alternateLyrics = {text: lyrics.value, link: field('writer_link').value, written, originalDraft};
                lyrics.value = restored?.text || '';
                field('writer_link').value = restored?.link || '';
                originalDraft = restored?.originalDraft;
                written = restored?.written || false;
                lyricsTab = tab;
                if (lyricsIdea) lyricsIdea.hidden = ideaPoem.hidden = true;
                updateLyrics();
            }
            setMode(false);
            go(2);
        }));
    }

    const checkPanel = root.querySelector('#create-v2-check');
    const checkCopy = JSON.parse(checkPanel.dataset.copy);
    const accept = checkPanel.querySelector('[data-accept]');
    const keep = checkPanel.querySelector('[data-keep]');
    const couplets = root.querySelector('#create-v2-couplets');
    const keptIssues = new Set();
    let checkedText, issues;
    let acknowledgedFit = '';

    function fitKey() {
        return JSON.stringify([lyrics.value, selectedLanguage(), style.value, selectedLength()]);
    }
    function useFullDraft() {
        return root.hasAttribute('data-admin-lengths') && !(selectedLanguage()==='ps' &&
            ['modern_ghazal','modern_emotional','sitar_mangay','qawwali'].includes(style.value));
    }
    function openMusic(seconds) {
        if (selectedLanguage() !== 'ps') return false;
        if (style.value === 'sitar_mangay') return JSON.parse(root.dataset.mangayLengths || '[]').includes(Number(seconds));
        if (style.value === 'qawwali') return JSON.parse(root.dataset.qawwaliLengths || '[]').includes(Number(seconds));
        return style.value === 'modern_emotional' && !!JSON.parse(root.dataset.classicalLimits || '{}')[seconds];
    }
    function classicalFit(seconds) {
        const cap = JSON.parse(root.dataset.classicalLimits || '{}')[seconds];
        if (!cap || selectedLanguage() !== 'ps' || style.value !== 'modern_ghazal') return null;
        const lines = ghazalLines(lyrics.value);
        const total = Math.floor(lines.length / 2);
        const sung = Math.min(total, cap);
        return {sung, left:total - sung, omitted:lines.length - 2*sung};
    }
    function omissions() {
        if (openMusic(selectedLength())) return null;
        const classical = classicalFit(selectedLength());
        if (classical) return classical.left ? classical : null;
        if (form.querySelector('[name=pronounce][type=checkbox]')?.checked === false) return null;
        if (Number(selectedLength()) >= 240) return null;
        return root.dataset.ghazalLimits && ghazalOmission(lyrics.value, selectedLanguage(), style.value,
            selectedLength(), JSON.parse(root.dataset.ghazalLimits), wordLimits);
    }
    couplets.querySelector('[data-change-style]').addEventListener('click', () => go(3));
    couplets.querySelector('[data-edit-lyrics]').addEventListener('click', () => go(2));
    couplets.querySelector('[data-proceed]').addEventListener('click', () => {
        acknowledgedFit = fitKey();
        go(6);
    });

    const cleanNote = root.querySelector('#create-v2-cleaned');
    cleanNote.hidden = pasted === null;
    const socialLine = new RegExp(root.dataset.socialLine || '(?!)', 'iu');
    function cleanSong(value) {
        if (['slow_ghazal', 'fast_ghazal', 'tappa', 'modern_tappa'].includes(style.value)) return cleanInput(value);
        const cleaned = cleanSongLines(value, socialLine);
        return root.hasAttribute('data-owner-preview') && cleaned === cleanLyrics(value) ? value : cleanInput(cleaned);
    }
    form.addEventListener('formdata', event => {
        // Send the original only while this is still its unedited preview.
        if (pasted !== null && event.formData.get('lyrics') === lyrics.value && cleanSong(pasted) === lyrics.value) {
            event.formData.set('lyrics', pasted);
        }
    });
    let splitSize = 0;

    function changedLyrics() {
        checkPanel.hidden = true;
        originalDraft = null;
        keptIssues.clear();
        splitSize = 0;
        updateLyrics();
        updateSuggestions();
        persist();
    }
    function cleanInput(value) {
        if (root.hasAttribute('data-owner-preview')) return value;
        const clean = cleanLyrics(value);
        return preview ? clean.split('\n').map(line => line.trim()).join('\n') : clean;
    }
    lyrics.addEventListener('paste', event => {
        if (!event.clipboardData || lyricsTab !== 'have') return;
        const incoming = event.clipboardData.getData('text/plain');
        if (!incoming) return;
        event.preventDefault();
        const start = lyrics.selectionStart;
        const original = lyrics.value.slice(0, start) + incoming + lyrics.value.slice(lyrics.selectionEnd);
        const clean = cleanSong(original);
        keepFormatting = false;
        pasted = original === clean ? null : original;
        cleanNote.hidden = pasted === null;
        lyrics.value = clean;
        const caret = cleanSong(original.slice(0, start + incoming.length)).length;
        lyrics.setSelectionRange(caret, caret);
        changedLyrics();
    });
    cleanNote.querySelector('button').addEventListener('click', () => {
        if (pasted === null) return;
        lyrics.value = pasted;
        pasted = null;
        keepFormatting = true;
        cleanNote.hidden = true;
        changedLyrics();
        lyrics.focus();
    });

    function checkLyrics() {
        if (lyricsTab !== 'have' || written) {
            if (preview && !keepFormatting) {
                const trimmed = lyrics.value.split('\n').map(line => line.trim()).join('\n');
                if (trimmed !== lyrics.value) {
                    lyrics.value = trimmed;
                    updateLyrics(); persist();
                }
            }
            return false;
        }
        if (!keepFormatting) {
            const clean = cleanSong(lyrics.value);
            if (clean !== lyrics.value) {
                pasted = lyrics.value;
                cleanNote.hidden = false;
                lyrics.value = clean;
                changedLyrics();
                return true;
            }
        }
        const text = lyrics.value;
        if (text !== checkedText) {
            issues = lyricChecks(text, splitSize);
            if (preview) issues = issues.filter(item => item.kind === 'sound');
            checkedText = text;
        }
        const pending = issues.filter(item => !keptIssues.has(item.kind + item.value));
        if (!pending.length) return false;
        const {kind, start, value} = pending[0];
        const sound = kind === 'sound';
        const splits = sound ? [] : pending.filter(item => item.cut);
        const group = sound ? [pending[0]] : splits.length ? splits : pending;
        const description = direction.value + (direction.value ? ' ' : '') + value;
        const over = sound && description.length > direction.maxLength;
        checkPanel.querySelector('small').hidden = !over;
        checkPanel.querySelector('p').textContent = sound ? checkCopy.sound : splits.length ? checkCopy.joined : checkCopy.manual;
        checkPanel.querySelector('mark').textContent = group.map(item => item.cut ? separate(item) : item.value).join('\n\n');
        accept.textContent = sound ? checkCopy.move : splits.length ? checkCopy.separate : checkCopy.edit;
        accept.disabled = over;
        keep.textContent = sound ? checkCopy.keep : checkCopy.correct;
        keep.onclick = () => {
            for (const item of group) keptIssues.add(item.kind + item.value);
            updateSuggestions();
            checkPanel.hidden = true;
            nextButton.click();
        };
        accept.onclick = () => {
            checkPanel.hidden = true;
            if (lyrics.value !== text) return;
            if (!sound && !splits.length) {
                updateSuggestions();
                lyrics.focus();
                lyrics.setSelectionRange(start, start + value.length);
                return;
            }
            if (sound) {
                direction.value = description;
                lyrics.value = text.slice(0, start) + text.slice(start + value.length).replace(/^[ \t]*\n/, '');
                direction.dispatchEvent(new Event('input', {bubbles:true}));
            } else {
                // Replace from the end so offsets always point into the reviewed text.
                let result = text;
                for (const item of splits.reverse()) {
                    result = result.slice(0, item.start) + separate(item) + result.slice(item.start + item.value.length);
                }
                lyrics.value = result;
                splitSize = letterCount(splits[0].value) / 2;
            }
            cleanNote.hidden = true;
            pasted = null;
            originalDraft = null;
            updateSuggestions();
            updateLyrics();
            persist();
            nextButton.click();
        };
        root.querySelector('#create-v2-lyrics-error').hidden = true;
        if (lyricsIdea) lyricsIdea.hidden = true;
        root.querySelectorAll('[data-occasion-tag]').forEach(tag => { tag.hidden = true; });
        offerSwitch(checkPanel);
        return true;
    }

    function unaffordable(length) {
        return Number(costs[length]) > Number(form.dataset.spendableBalance);
    }
    const poem = root.querySelector('[data-poem-language]');
    poem?.setup(lyrics, selectedLanguage, code => {
        restoreRadio('language', code);
        restoreRadio('song_length', lengths[code] || selectedLength());
        updateStyles();
        updateLyrics();
        persist();
    });
    function go(step, focus = true) {
        if (Number(step) === 3 && !bedMode && poem && lyrics.value.trim()) {
            return poem.check(() => showStep(step, focus));
        }
        return showStep(step, focus);
    }
    function showStep(step, focus) {
        if (steps && Number(step) !== 6) return steps.route(Number(step));
        if (!steps && currentStep === 2 && Number(step) > 2 && !bedMode && (checkLyrics() || !validateLyrics())) return;
        if (Number(step) === 6 && !bedMode && unaffordable(selectedLength())) {
            go(5);
            window.showCreditOffer('length', undefined, selectedLength(), costs[selectedLength()]);
            return;
        }
        if (!checkPanel.hidden) updateSuggestions();
        checkPanel.hidden = couplets.hidden = true;
        if (Number(step) === 6 && !bedMode && acknowledgedFit !== fitKey()) {
            const fit = omissions();
            if (fit) {
                if (steps) steps.showFit(fit);
                else if (currentStep !== 5) go(5);
                const duration = JSON.parse(couplets.dataset.lengths)[selectedLength()];
                const template = fit.sung === 1 ? checkCopy.fit_one : checkCopy.fit;
                couplets.querySelector('p').textContent = template.replace(':length', duration)
                    .replace(':n', formatNumber(fit.sung)).replace(':m', formatNumber(fit.left));
                return offerSwitch(couplets);
            }
        }
        if (steps) return steps.route(6);
        screen.hidden = true;
        if (lyricsIdea) lyricsIdea.hidden = ideaPoem.hidden = true;
        currentStep = Math.min(6, Math.max(1, Number(step)));
        furthestStep = Math.max(furthestStep, currentStep);
        wizard.querySelectorAll('[data-step]').forEach(panel => { panel.hidden = Number(panel.dataset.step) !== currentStep; });
        root.querySelectorAll('[data-step-target]').forEach(button => {
            const number = Number(button.dataset.stepTarget);
            button.disabled = number > furthestStep;
            button.classList.toggle('is-complete', number < currentStep);
            button.classList.toggle('is-current', number === currentStep);
            if (number === currentStep) button.setAttribute('aria-current', 'step'); else button.removeAttribute('aria-current');
        });
        startTarget.disabled = furthestStep === 1;
        startTarget.classList.remove('is-current');
        startTarget.removeAttribute('aria-current');
        startTarget.classList.toggle('is-complete', currentStep > 1);
        root.querySelector('#create-v2-step-count').textContent = labels.step_count.replace(':step', currentStep === 1 ? 1 : currentStep + 1);
        root.querySelector('#create-v2-step-actions').hidden = currentStep === 6;
        recordStep();
        if (currentStep === 5) suggestLength();
        updateCost();
        updateReview();
        syncMainAction();
        persist();
        if (focus) {
            root.querySelector(`#create-v2-heading-${currentStep}`).focus({preventScroll: true});
            root.scrollIntoView({behavior: 'instant', block: 'start'});
            if (currentStep === 5 && innerWidth <= 600 && wordWarning.hidden) {
                const bottom = root.querySelector('#create-v2-step-actions').getBoundingClientRect().top;
                const last = lengthInputs.at(-1).closest('label').getBoundingClientRect();
                const first = lengthInputs[0].closest('label').getBoundingClientRect();
                const shift = Math.min(last.bottom + 12 - bottom, first.top - 64);
                if (shift > 0) window.scrollBy({top:shift, behavior:'instant'});
            }
        }
    }
    function setMode(isBed) {
        bedMode = isBed;
        wizard.disabled = isBed; wizard.hidden = isBed;
        bed.disabled = !isBed; bed.hidden = !isBed;
        form.action = isBed ? form.dataset.bedAction : form.dataset.songAction;
        root.querySelector('#create-v2-progress').hidden = isBed;
        root.querySelector('#create-v2-page-title').textContent = isBed ? root.dataset.backgroundMusic : root.dataset.createTitle;
        updateCost(); persist();
    }
    const formatNumber = root.dataset.numberLocale
        ? new Intl.NumberFormat(root.dataset.numberLocale).format : String;
    const arabicCounts = JSON.parse(root.dataset.arabicCounts || 'null');
    function arabicCount(forms, count) {
        const ending = count % 100;
        const choice = count >= 100 && ending >= 3 ? ending : count;
        const index = choice <= 2 ? choice : choice <= 10 ? 3 : choice < 100 ? 4 : 5;
        return forms[index].replace(':count', formatNumber(count));
    }
    const singularUnits = JSON.parse(root.dataset.singularCountUnits || '{}');
    const singularWords = Object.keys(singularUnits);
    const singularPattern = singularWords.length
        ? new RegExp('(?<![\\d.,]|\\d\\s)([01]\\s+)(' + singularWords.join('|') + ')\\b', 'gu')
        : null;
    const agreeWithCounts = text => singularPattern
        ? text.replace(singularPattern, (_, count, word) => count + singularUnits[word])
        : text;
    function creditCount(count, fallback = formatNumber(count)) {
        return arabicCounts ? arabicCount(arabicCounts.points, count) : agreeWithCounts(labels.credit_count.replace(':count', fallback));
    }
    const groupCounts = arabicCounts || root.dataset.characterUnit;
    const characterCount = value => groupCounts ? formatNumber(countLyricsCharacters(value, config)) : countLyricsCharacters(value, config);
    function showQuote(price, balance) {
        const quote = root.querySelector('[data-quote]');
        const labels = quote.dataset;
        const delta = balance - price;
        const summary = delta < 0 ? labels.short.replace(':n', creditCount(-delta)) : '';
        const duration = bedMode ? labels.bed : wordLengths[selectedLength()];
        quote.textContent = duration + ' · ' + creditCount(price) + (delta < 0 ? ' — ' + summary : '');
        quote.hidden = true;
        const badge = document.querySelector('.sh-nav__credits-pill strong bdi');
        if (badge) badge.textContent = formatNumber(balance);
        root.querySelectorAll('[data-affordable]').forEach(group => {
            group.replaceChildren();
            if (!bedMode && delta < 0 && currentStep === 5) lengthInputs.filter(input =>
                !input.disabled && Number(input.value) < Number(selectedLength()) && costs[input.value] <= balance
            ).forEach(input => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'sh-btn sh-btn--ghost';
                button.textContent = wordLengths[input.value] + ' · ' + creditCount(costs[input.value]);
                button.onclick = () => {
                    input.checked = true;
                    input.dispatchEvent(new Event('change', {bubbles:true}));
                    if (!wordWarning.hidden) {
                        go(5);
                        wordWarning.tabIndex = -1;
                        wordWarning.focus({preventScroll:true});
                        wordWarning.scrollIntoView({block:'center'});
                    }
                };
                group.append(button);
            });
            group.hidden = !group.childElementCount;
        });
    }
    function refreshPrices() {
        return fetch(root.dataset.pricingUrl, {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:AbortSignal.timeout(10000)})
            .then(response => {if (!response.ok) throw new Error('pricing'); return response.json();})
            .then(data => {
                Object.keys(costs).forEach(seconds => { costs[seconds] = data.prices['credit_cost_song_'+seconds];
                    const input = form.querySelector('[name=song_length][value="'+seconds+'"]');
                    input?.closest('label')?.querySelector('.create-v2__option-cost')?.replaceChildren(document.createTextNode(creditCount(costs[seconds])));
                });
                form.dataset.bedCost=data.prices.credit_cost_bed;form.dataset.spendableBalance=data.spendable;updateCost();
                root.querySelector('#create-v2-bed-submit').textContent=root.dataset.bedPriceTemplate.replace('__CREDITS__', arabicCounts ? creditCount(data.prices.credit_cost_bed) : data.prices.credit_cost_bed);
            });
    }
    function updateCost() {
        const cost = Number(costs[selectedLength()]);
        form.dataset.actionCost = String(bedMode ? Number(form.dataset.bedCost) : cost);
        form.querySelector('[name=quoted_cost]').value = form.dataset.actionCost;
        showQuote(Number(form.dataset.actionCost), Number(form.dataset.spendableBalance));
        root.querySelector('#create-v2-uses-balance').textContent = agreeWithCounts(root.dataset.usesTemplate
            .replace('__CREDITS__', arabicCounts ? creditCount(cost) : cost)
            .replace('__BALANCE__', arabicCounts
                ? creditCount(Math.max(0, Number(form.dataset.spendableBalance) - cost))
                : formatNumber(Math.max(0, Number(form.dataset.spendableBalance) - cost))));
        if (!bedMode && cost > Number(form.dataset.spendableBalance)) {
            root.querySelector('#create-v2-uses-balance').textContent = root.querySelector('[data-quote]').textContent;
        }
    }
    form.querySelector('[name=pronounce][type=checkbox]')?.addEventListener('change', updateWordGuidance);
    function updateWordGuidance() {
        const target = lengthInputs.find(input => wordCount <= wordLimits[input.value]);
        const native = lyricMeasure?.units !== undefined;
        const fitText = native
            ? (target ? wordFit.dataset.nativeFit.replace('__LENGTH__', wordLengths[target.value]) : wordFit.dataset.nativeLong)
            : target ? wordFit.dataset.fit.replace('__LENGTH__', wordLengths[target.value]) : wordFit.dataset.long;
        if (native) {
            const unit = selectedLanguage() === 'ko' ? wordFit.dataset.hangulUnits : wordFit.dataset.japaneseUnits;
            const count = unit.replace('__COUNT__', formatNumber(lyricMeasure.units));
            const measure = lyricMeasure.latin
                ? wordFit.dataset.mixedUnits.replace('__NATIVE__', count).replace('__LATIN__', formatNumber(lyricMeasure.latin))
                : count;
            wordFit.textContent = fitText.replace('__MEASURE__', measure);
        } else {
            wordFit.textContent = agreeWithCounts(fitText.replace('__COUNT__', groupCounts ? formatNumber(wordCount) : wordCount));
        }
        wordFit.hidden = wordCount === 0;

        const chosen = selectedLength();
        const description = root.querySelector('[data-style-choice="modern_ghazal"] small[data-original]');
        if (description) description.textContent = JSON.parse(root.dataset.classicalLimits)[chosen] ? root.dataset.classicalDescription : description.dataset.original;
        const reviewFit = root.querySelector('[data-review-fit]');
        couplets.hidden = true;
        const literal = form.querySelector('[name=pronounce][type=checkbox]')?.checked === false;
        const classical = classicalFit(chosen);
        const estimate = openMusic(chosen) ? openMusicSeconds(lyrics.value, chosen, style.value === 'qawwali') : classical?.sung && JSON.parse(root.dataset.classicalTimes)[chosen][classical.sung];
        for (const note of root.querySelectorAll('[data-classical-time]')) {
            note.hidden = !estimate;
            const time = Math.floor(estimate / 60) + ':' + String(estimate % 60).padStart(2, '0');
            note.textContent = estimate ? root.dataset.expected.replace(':time', '\u2066' + time + '\u2069') : '';
        }
        const omitted = useFullDraft() || openMusic(chosen) ? 0 : classical?.omitted ?? (chosen < 240 && (literal || root.hasAttribute('data-owner-preview') && selectedLanguage() === 'fa_ir') ? 0 : omittedLines(lyrics.value, selectedLanguage(), style.value, chosen, wordLimits,
            lengthRules[selectedLanguage()], JSON.parse(root.dataset.ghazalLimits),
            JSON.parse(root.dataset.tappaLimits), JSON.parse(root.dataset.chaharparehLimits)));
        const invalid = chosen < 240 && chaharparehFit(lyrics.value, selectedLanguage(), style.value, chosen,
            JSON.parse(root.dataset.chaharparehLimits)) === 'required';
        reviewFit.hidden = wordWarning.hidden = !omitted;
        reviewFit.textContent = wordWarningText.textContent = invalid ? root.dataset.chaharparehRequired
            : omissionForms ? omissionWarning(omissionForms,
                lengthInputs.find(input => input.value === chosen).closest('label').querySelector('strong').textContent.trim(),
                Number(chosen), omitted, document.documentElement.lang, formatNumber)
            : root.dataset.leftOut.replace(':count', formatNumber(omitted));
        if (!omitted) return;
        const longer = lengthInputs.find(input => Number(input.value) > Number(chosen) && !input.disabled);
        chooseLonger.hidden = !longer;
        if (longer) {
            chooseLonger.dataset.length = longer.value;
            chooseLonger.textContent = chooseLongerLabels[longer.value];
        }
    }
    function suggestLength() {
        if (root.hasAttribute('data-admin-lengths') && !chosenLength) {
            updateLength();
            const options=lengthInputs.filter(input=>!input.disabled && Number(input.value)>=60);
            const best=options.find(input=>wordCount<=wordLimits[input.value]) || options.at(-1);
            if (best) { restoreRadio('song_length',best.value); updateLength(); }
            return;
        }
        if (!chosenLength && (!lengths[selectedLanguage()] || unaffordable(selectedLength()))) {
            const available = lengthInputs.filter(input => !input.disabled && !unaffordable(input.value));
            const best = available.find(input => wordCount <= wordLimits[input.value]) || available.at(-1);
            if (best) {
                restoreRadio('song_length', best.value);
                updateLength();
            }
        }
    }
    function updateLength() {
        const language = selectedLanguage();
        const ps = language === 'ps';
        const experimental = languageSupport[language] === 'experimental';
        const allowed = seconds => !ps || !['sitar_mangay','qawwali'].includes(style.value) || openMusic(seconds);
        const allowFour = allowed(240) && !(ps && ['modern_emotional','modern_ghazal'].includes(style.value)) && root.dataset.fourLanguages?.split(',').includes(language);
        const four = lengthInputs.find(input => input.value === '240');
        if (four) { four.disabled = !allowFour; four.closest('label').hidden = !allowFour; }
        const writerFour = root.querySelector('[data-writer-length="240"]');
        if (writerFour) writerFour.disabled = !allowFour;
        const allowFive = allowed(300) && root.dataset.fiveLanguages?.split(',').includes(language);
        const five = lengthInputs.find(input => input.value === '300');
        if (five) {
            if (root.hasAttribute('data-admin-lengths')) five.closest('label').hidden=!allowFive;
            five.disabled = !allowFive;
            if (five.disabled && five.checked) restoreRadio('song_length', defaultLength(language));
        }
        const writerFive = root.querySelector('[data-writer-length="300"]');
        if (writerFive) writerFive.disabled = !allowFive;
        const blocked = JSON.parse(root.dataset.unavailable || '{}')[language] || [];
        if (root.hasAttribute('data-admin-lengths')) {
            blocked.push(30);
            const shortWriter=root.querySelector('[data-writer-length="30"]');
            if (shortWriter) shortWriter.hidden=true;
        }
        for (const seconds of [30,60,180]) {
            if (!allowed(seconds)) blocked.push(seconds);
        }
        for (const seconds of [30,60]) {
            const choice = lengthInputs.find(input => Number(input.value) === seconds);
            const writer = root.querySelector('[data-writer-length="'+seconds+'"]');
            if (choice) { choice.disabled = blocked.includes(seconds); choice.closest('label').hidden = choice.disabled; }
            if (writer) writer.disabled = blocked.includes(seconds);
        }
        const allowThreeMinutes = threeMinuteLanguages.includes(language) && !blocked.includes(180);
        const longest = lengthInputs.find(input => input.value === '180');
        if (longest) {
            if (root.hasAttribute('data-admin-lengths')) longest.closest('label').hidden=!allowThreeMinutes;
            longest.disabled = !allowThreeMinutes;
            if (!allowThreeMinutes && longest.checked) restoreRadio('song_length', defaultLength(selectedLanguage()));
        }
        if (lengthInputs.some(input => input.disabled && input.checked)) {
            const next = lengthInputs.find(input => !input.disabled);
            if (next) restoreRadio('song_length', next.value);
        }
        const writerLongest = root.querySelector('[data-writer-length="180"]');
        if (writerLongest) writerLongest.disabled = !allowThreeMinutes;
        root.querySelector('#create-v2-pashto').dataset.lengthSupport = languageSupport[language];
        root.querySelectorAll('[data-length-tag], [data-length-description]').forEach(label => {
            label.textContent = label.dataset.lengthDescription === '180' && !allowThreeMinutes
                ? labels.review.unavailable
                : label.dataset[ps && label.dataset.lengthDescription ? 'pashto' : (experimental ? 'experimental' : 'standard')];
        });
        updateWordGuidance(); syncWriter(); updateCost(); updateReview();
    }
    function updateReview() {
        const styleLabel = style.selectedOptions[0]?.textContent || labels.style_default;
        const styleSummary = direction.value.trim() ? `${styleLabel} · ${direction.value.trim()}` : styleLabel;
        const values = {language: languages[selectedLanguage()].english, lyrics: lyrics.value.trim().split(lyricLineBreak, 1)[0] || labels.review.add_lyrics, style: styleSummary, voice: selectedVoiceInput()?.dataset.voiceLabel || labels.review[selectedVoice()], length: selectedLength() === '240' ? root.dataset.four : selectedLength() === '300' ? root.dataset.five : selectedLength() === '180' ? labels.review.minutes : labels.review.seconds.replace(':count', selectedLength())};
        root.querySelectorAll('[data-review-value]').forEach(label => { label.textContent = values[label.dataset.reviewValue]; });
    }
    function updateStyles() {
        const previous = style.dataset.selected || style.value;
        const choices = {'': labels.style_default, ...styles[selectedLanguage()]};
        if (!threeMinuteLanguages.includes(selectedLanguage())) delete choices.fast_ghazal;
        style.replaceChildren();
        const cards = root.querySelector('#create-v2-style-cards'); cards.replaceChildren();
        for (const [value, label] of Object.entries(choices)) {
            const option = document.createElement('option'); option.value = value; option.textContent = label; option.selected = value === previous; style.append(option);
            if (selectedLanguage() === 'ps' && labels.pashto_groups[value]) {
                const heading = document.createElement('h3');
                heading.textContent = labels.pashto_groups[value];
                cards.append(heading);
            }
            const button = document.createElement('button'); button.type = 'button'; button.className = 'create-v2__style-card'; button.dataset.styleChoice = value;
            const title = document.createElement('strong'); title.textContent = label;
            const subtitle = document.createElement('small');
            subtitle.textContent = value ? labels.style_descriptions[selectedLanguage()][value] : labels.style_default_description;
            if (value === 'modern_ghazal' && selectedLanguage() === 'ps' && root.dataset.classicalLimits) {
                title.textContent = root.dataset.classicalName || label;
                subtitle.dataset.original = subtitle.textContent;
                if (JSON.parse(root.dataset.classicalLimits)[selectedLength()]) subtitle.textContent = root.dataset.classicalDescription;
            }
            button.append(title, subtitle);
            if (value === 'fast_ghazal') {
                const limit = document.createElement('small');
                limit.textContent = wordLengths['180'];
                if (preview) subtitle.after(limit);
                else subtitle.textContent = limit.textContent;
            }
            const check = document.createElement('span'); check.className = 'create-v2__check'; check.setAttribute('aria-hidden', 'true'); check.textContent = '✓';
            button.append(check); cards.append(button);
        }
        style.dataset.selected = '';
        syncStyleCards(); updateDirectionChips(); updateSuggestions();
        root.querySelector('#create-v2-style-subtitle').textContent = labels.styles_for_language.replace(':language', languages[selectedLanguage()].in_sentence);
        const selectedCard = root.querySelector('#create-v2-selected-language');
        selectedCard.dataset.language = selectedLanguage();
        const names = languages[selectedLanguage()];
        const hideDuplicate = names.native === names.english;
        for (const id of ['create-v2-selected-english', 'create-v2-lyrics-language-english']) {
            root.querySelector('#'+id).hidden = hideDuplicate;
        }
        const language = selectedLanguage();
        lyricMeasure = measureLyrics(lyrics.value, lengthRules[language]);
        wordCount = lyricMeasure.words;
        const emptyDirection = config.languageScripts[language] === 'arabic' ? 'rtl' : 'ltr';
        lyrics.dataset.emptyDirection = emptyDirection;
        if (language === 'hi' || language === 'ja' || language === 'ko') lyrics.lang = language;
        else lyrics.removeAttribute('lang');
        lyrics.dataset.songLanguage = language;
        if (topic) {
            topic.dataset.emptyDirection = emptyDirection;
            topic.dataset.songLanguage = language;
        }
        for (const id of ['create-v2-selected-native', 'create-v2-lyrics-language-native']) {
            const nativeName = root.querySelector('#' + id);
            nativeName.dir = emptyDirection;
            nativeName.textContent = names.native;
        }
        root.querySelector('#create-v2-selected-english').textContent = languages[selectedLanguage()].english;
        root.querySelector('#create-v2-lyrics-language-english').textContent = languages[selectedLanguage()].english;
        const lyricsHelp = root.querySelector('#create-v2-lyrics-language-help');
        lyricsHelp.textContent = lyricsHelp.dataset.template;
        filterLanguages();
        updateLength();
    }
    const normalizeDirectionTerm = value => value.normalize('NFKC').trim().replace(/\s+/gu, ' ').toLocaleLowerCase();
    function syncDirectionChips() {
        const terms = direction.value.split(',').map(normalizeDirectionTerm);
        root.querySelectorAll('[data-sound-chip]').forEach(button => button.setAttribute('aria-pressed', String(terms.includes(normalizeDirectionTerm(button.dataset.soundChip)))));
    }
    function updateDirectionChips() {
        const language = selectedLanguage();
        const [placeholder, example] = labels.sound_examples[language] || labels.sound_examples.en;
        direction.placeholder = placeholder;
        root.querySelector('#create-v2-direction-example').textContent = example;
        const chips = soundChips(language);
        const container = root.querySelector('#create-v2-direction-chips');
        container.replaceChildren();
        chips.forEach(text => {
            const button = document.createElement('button'); button.type = 'button'; button.className = 'sh-btn sh-btn--ghost create-v2__sound-chip';
            button.dataset.soundChip = text; button.textContent = '+ ' + labels.sound_labels[text]; container.append(button);
        });
        syncDirectionChips();
    }
    function soundChips(language) {
        const traditional = ['Rubab', 'Tabla', 'Harmonium', 'Slow & emotional', 'Wedding', 'Upbeat'];
        return ({
            ps: traditional, fa_af: traditional, fa: traditional,
            fa_ir: ['Santur', 'Piano', 'Strings', 'Percussion', 'Slow & emotional', 'Upbeat'],
            ur: ['Tabla', 'Harmonium', 'Sitar', 'Slow & emotional', 'Wedding', 'Upbeat'],
            hi: ['Dhol', 'Tabla', 'Sitar', 'Strings', 'Wedding', 'Upbeat'],
            ar: ['Oud', 'Qanun', 'Darbuka', 'Slow & emotional', 'Wedding', 'Upbeat'],
            es: ['Acoustic guitar', 'Percussion', 'Brass', 'Piano', 'Slow & emotional', 'Upbeat'],
            pt: ['Acoustic guitar', 'Percussion', 'Piano', 'Strings', 'Slow & emotional', 'Upbeat'],
        })[language] || ['Piano', 'Acoustic guitar', 'Strings', 'Drums', 'Slow & emotional', 'Upbeat'];
    }
    let priorVoice;
    function syncStyleCards() {
        root.querySelectorAll('[data-style-choice]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.styleChoice === style.value)));
        if (!root.hasAttribute('data-poem-reading')) return;
        const spoken = style.value === 'recitation';
        const heading = root.querySelector('#create-v2-heading-4');
        heading.dataset.songHeading ??= heading.textContent;
        heading.textContent = spoken ? heading.dataset.voiceHeading : heading.dataset.songHeading;
        if (spoken) priorVoice ??= selectedVoice();
        wizard.querySelectorAll('[name="voice"]').forEach(input => {
            input.disabled = spoken && !['male', 'female'].includes(input.value);
            input.closest('label').style.display = input.disabled ? 'none' : '';
            input.closest('label').querySelector('small').style.display = spoken ? 'none' : '';
        });
        if (spoken && !['male', 'female'].includes(selectedVoice())) restoreRadio('voice', 'male');
        if (!spoken && priorVoice) { restoreRadio('voice', priorVoice); priorVoice = null; }
    }
    function updateSuggestions() {
        const tags = root.querySelectorAll('[data-occasion-tag]');
        const occasion = field('occasion').value === 'none' ? null
            : detectOccasion((lyricsTab === 'write' || written) ? topic?.value || '' : '', occasionWords) || detectOccasion(lyrics.value, occasionWords);
        const arrangement = occasionDirections[selectedLanguage()]?.[occasion];
        tags.forEach(tag => {
            tag.hidden = !arrangement || !!style.value || !!direction.value;
            if (!tag.hidden) tag.querySelector('p').textContent = smart.occasion_tag.replace(':occasion', smart.occasions[occasion]).replace(':direction', arrangement);
        });

    }
    root.querySelectorAll('[data-occasion-tag] button').forEach(button => button.addEventListener('click', () => {
        field('occasion').value = 'none'; updateSuggestions(); persist();
    }));
    form.addEventListener('input', updateSuggestions);
    form.addEventListener('change', updateSuggestions);
    const lyricsIdea = root.querySelector('#create-v2-lyrics-idea');
    const ideaPoem = root.querySelector('#create-v2-idea-poem');
    const nextButton = root.querySelector('#create-v2-next');
    const actionLabel = nextButton.querySelector('[data-writing-text]');
    const nextLabel = actionLabel.textContent;
    const needsLyrics = () => writerEnabled && currentStep === 2 && lyricsTab === 'write' && !lyrics.value.trim();
    let writeLyrics;

    function syncMainAction() {
        const busy = currentStep === 2 && writing;
        const generate = needsLyrics();
        nextButton.disabled = busy;
        nextButton.setAttribute('aria-busy', String(busy));
        nextButton.querySelector('[data-writing-spinner]').hidden = !busy;
        nextButton.querySelector('[data-next-arrow]').hidden = busy || generate;
        actionLabel.textContent = busy ? writerText.writing : currentStep === 1 || (currentStep === 2 && !written) ? actionLabel.dataset.continue : nextLabel;
    }

    function syncWriter() {
        updateSuggestions();
        lyrics.placeholder = languages[selectedLanguage()].lyrics;
        if (!writerEnabled) return;
        topic.placeholder = languages[selectedLanguage()].idea;
        const writingTab = lyricsTab === 'write';
        const heading = root.querySelector('#create-v2-heading-2');
        heading.textContent = writingTab && root.dataset.page !== 'lyrics' ? heading.dataset.idea : heading.dataset.poem;
        startTarget.disabled = writing || (screen.hidden && furthestStep === 1);
        const help = root.querySelector('#create-v2-lyrics-language-help');
        const template = writingTab ? help.dataset.writeTemplate : help.dataset.template;
        help.textContent = template;
        const progress = root.querySelector('#writer-progress');
        if (writing && !progress.open) progress.showModal();
        if (!writing && progress.open) progress.close();
        root.querySelector('#create-v2-writer').hidden = !writingTab;
        root.querySelector('#create-v2-lyrics-editor').hidden = writingTab && root.dataset.page !== 'lyrics' && !lyrics.value.trim();
        root.querySelector('#create-v2-written').hidden = !written;
        root.querySelector('#writer-shortened').hidden = !written || !originalDraft || lyrics.value === originalDraft;
        root.querySelectorAll('[data-writer-length]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.writerLength === selectedLength())));
        const again = root.querySelector('#create-v2-write');
        again.hidden = !lyrics.value.trim();
        again.disabled = writing;
        syncMainAction();
    }
    if (writerEnabled) {
        const error = root.querySelector('#create-v2-writer-error');
        root.querySelector('#writer-progress').addEventListener('cancel', event => event.preventDefault());
        root.querySelector('#create-v2-keep-lyrics').addEventListener('click', () => {
            keptLyrics.add(lyrics.value);
            lyricsIdea.hidden = true;
            go(3);
        });
        root.querySelector('#create-v2-keep-idea').addEventListener('click', () => {
            keptIdea = topic.value.trim();
            ideaPoem.hidden = true;
            if (steps) return steps.advance();
            writeLyrics();
        });
        root.querySelector('#create-v2-move-idea').addEventListener('click', () => {
            lyricsIdea.hidden = true; topic.value = lyrics.value; lyrics.value = ''; field('writer_link').value = ''; written = false;
            alternateLyrics = null;
            lyricsTab = 'write'; topic.dispatchEvent(new Event('input', {bubbles:true})); updateLyrics(); topic.focus(); persist();
        });
        root.querySelector('#create-v2-use-poem').addEventListener('click', () => {
            ideaPoem.hidden = true; lyrics.value = topic.value; topic.value = ''; field('writer_link').value = ''; written = false;
            alternateLyrics = null;
            keptLyrics.add(lyrics.value); lyricsTab = 'have'; updateTopicCount();
            lyrics.dispatchEvent(new Event('input', {bubbles:true})); lyrics.focus();
        });
        const updateTopicCount = () => { root.querySelector('#create-v2-topic-count').textContent = characterCount(topic.value); };
        updateTopicCount();
        topic.addEventListener('input', () => { ideaPoem.hidden = true; updateTopicCount(); error.hidden = true; topic.dataset.arabic = String(/\p{Script=Arabic}/u.test(topic.value)); persist(); });
        root.querySelectorAll('[data-writer-length]').forEach(button => button.addEventListener('click', () => {
            restoreRadio('song_length', button.dataset.writerLength);
            wizard.querySelector('[name="song_length"]:checked').dispatchEvent(new Event('change', {bubbles: true}));
        }));
        writeLyrics = async () => {
            if (writing || submitting) return;
            const text = topic.value.trim();
            if (!text || countLyricsCharacters(topic.value, config) > Number(topic.dataset.characterLimit)) {
                error.textContent = text ? writerText.topic_error.replace(':max', topic.dataset.characterLimit) : writerText.empty_idea;
                error.hidden = false;
                topic.focus();
                error.scrollIntoView({block: 'nearest'});
                return;
            }
            const snapshot = {language: selectedLanguage(), song_length: Number(selectedLength()), topic: topic.value.trim(), style: style.value, creative_direction: direction.value, occasion: field('occasion').value};
            const previous = lyrics.value;
            writing = true; error.hidden = true; syncWriter();
            const controller = new AbortController(); const timer = setTimeout(() => controller.abort(), (writerTimeouts[Math.min(180, snapshot.song_length)] + writerTimeoutMargin) * 1000);
            let publicFailure = null;
            try {
                const response = await fetch(root.dataset.lyricsUrl, {
                    method: 'POST', signal: controller.signal, credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                    body: JSON.stringify(snapshot),
                });
                const result = await response.json();
                if (!response.ok && typeof result.error_code === 'string' && typeof result.message === 'string') publicFailure = result;
                if (!response.ok || typeof result.lyrics !== 'string' || !result.lyrics.trim()) throw new Error('lyrics_unavailable');
                if (selectedLanguage() !== snapshot.language || Number(selectedLength()) !== snapshot.song_length || lyrics.value !== previous || topic.value.trim() !== snapshot.topic || style.value !== snapshot.style || direction.value !== snapshot.creative_direction || field('occasion').value !== snapshot.occasion || bedMode) throw new Error('context_changed');
                // The page can predate an Admin limit edit; use the current server limit.
                if (Number.isSafeInteger(result.lyrics_max_chars) && result.lyrics_max_chars > 0) {
                    lyrics.dataset.characterLimit = groupCounts ? formatNumber(result.lyrics_max_chars) : String(result.lyrics_max_chars);
                    lyrics.removeAttribute('maxlength');
                    const limitLabel = root.querySelector('#create-v2-lyrics-limit');
                    if (limitLabel) limitLabel.textContent = groupCounts ? formatNumber(result.lyrics_max_chars) : String(result.lyrics_max_chars);
                    else {
                        const counter = root.querySelector('#create-v2-lyrics-count');
                        counter.parentElement.replaceChildren(counter, ' / ', groupCounts ? formatNumber(result.lyrics_max_chars) : String(result.lyrics_max_chars));
                        if (root.dataset.characterUnit) counter.parentElement.append(' ' + root.dataset.characterUnit);
                    }
                }
                lengths[snapshot.language] = String(snapshot.song_length);
                originalDraft = result.lyrics;
                lyrics.value = result.lyrics; field('writer_link').value = result.writer_link || ''; written = true; syncWriter();
                lyrics.dispatchEvent(new Event('input', {bubbles: true}));
            } catch {
                error.textContent = controller.signal.aborted ? writerText.timeout : publicFailure?.message || writerText.error;
                const helpUrl = publicFailure?.help_url || error.dataset.defaultHelp;
                if (helpUrl && error.dataset.helpLabel) {
                    const link = document.createElement('a');
                    link.href = helpUrl;
                    link.textContent = error.dataset.helpLabel;
                    error.append(' ', link);
                }
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'sh-btn sh-btn--secondary sh-btn--sm';
                retry.textContent = writerText.retry;
                retry.addEventListener('click', writeLyrics);
                error.append(' ', retry);
                error.hidden = false;
            } finally {
                clearTimeout(timer); writing = false; syncWriter(); persist();
                if (!error.hidden) error.querySelector('button')?.focus();
                else if (written) lyrics.focus();
                steps?.writerFinished(error.hidden && written);
            }
        };
        root.querySelector('#create-v2-write').addEventListener('click', writeLyrics);
    }
    function updateLyrics() {
        lyricMeasure = measureLyrics(lyrics.value, lengthRules[selectedLanguage()]);
        wordCount = lyricMeasure.words;
        updateWordGuidance();
        root.querySelector('#create-v2-lyrics-count').textContent = characterCount(lyrics.value);
        lyrics.dir = 'auto'; lyrics.dataset.arabic = String(/\p{Script=Arabic}/u.test(lyrics.value));
        root.querySelector('#create-v2-lyrics-error').hidden = true;
        syncWriter(); updateReview();
        steps?.markLines();
    }
    function validateLyrics() {
        const maximum = Number(lyrics.dataset.characterLimit);
        const tooLong = countLyricsCharacters(lyrics.value, config) > maximum;
        const words = cleanLyrics(lyrics.value).split('\n').some(line => !/^\s*\[[^\]]+\]\s*$/u.test(line) && /[\p{L}\p{N}]/u.test(line));
        if (!words || tooLong) {
            go(2);
            if (needsLyrics() && !steps) { topic.focus(); return false; }
            const error = root.querySelector('#create-v2-lyrics-error');
            error.textContent = tooLong ? labels.lyrics_too_long.replace(':maximum', maximum) : labels.lyrics_required;
            error.hidden = false; lyrics.focus(); return false;
        }
        return true;
    }
    function changeLanguage() {
        poem?.resetDecision();
        restoreRadio('song_length', chosenLength || lengths[selectedLanguage()] || defaultLength(selectedLanguage()));
        updateStyles();
        if (steps) return steps.languageChanged();
        advanceLanguage();
    }
    // A label click already dispatches change. Advancing on both events skips the editor on Change.
    languageInputs.forEach(input => input.addEventListener('change', changeLanguage));
    function selectLanguage(code) {
        restoreRadio('language', code);
        wizard.querySelector('[name="language"]:checked').dispatchEvent(new Event('change', {bubbles: true}));
    }
    function filterLanguages() {
        const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
        const query = normalize(search.value);
        root.querySelectorAll('.create-v2__language-row').forEach(row => {
            row.hidden = (!preview && row.querySelector('input').checked) || !normalize(row.dataset.search).includes(query);
        });
        root.querySelector('#create-v2-language-empty').hidden = [...root.querySelectorAll('.create-v2__language-row')].some(row => !row.hidden);
    }
    search.addEventListener('input', filterLanguages);
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const matches = [...root.querySelectorAll('.create-v2__language-row')].filter(row => !row.hidden);
        if (matches.length === 1) selectLanguage(matches[0].querySelector('input').value);
    });
    root.querySelector('#create-v2-style-cards').addEventListener('click', event => {
        const button = event.target.closest('[data-style-choice]'); if (!button) return;
        style.value = button.dataset.styleChoice; updateLength(); syncStyleCards(); updateSuggestions(); updateWordGuidance(); updateReview(); persist();
    });
    style.addEventListener('change', () => { updateLength(); syncStyleCards(); updateWordGuidance(); persist(); updateReview(); });
    direction.addEventListener('input', () => {
        root.querySelector('#create-v2-direction-status').hidden = true;
        syncDirectionChips(); updateReview(); persist();
    });
    root.querySelector('#create-v2-direction-chips').addEventListener('click', event => {
        const button = event.target.closest('[data-sound-chip]'); if (!button) return;
        const term = button.dataset.soundChip;
        if (direction.value.split(',').map(normalizeDirectionTerm).includes(normalizeDirectionTerm(term))) return;
        const existing = direction.value.trim().replace(/[,\s]+$/u, '');
        const candidate = existing ? `${existing}, ${term}` : term;
        if (candidate.length > direction.maxLength) { root.querySelector('#create-v2-direction-status').hidden = false; return; }
        direction.value = candidate;
        direction.dispatchEvent(new Event('input', {bubbles: true}));
    });
    wizard.querySelectorAll('[name="voice"]').forEach(input => {
        if (preview) return;
        input.addEventListener('change', () => go(5));
        input.closest('label').addEventListener('click', () => queueMicrotask(() => { if (currentStep === 4 && input.checked) go(5); }));
    });
    lengthInputs.forEach(input => input.addEventListener('click', event => {
        if (unaffordable(input.value)) {
            event.preventDefault();
            window.showCreditOffer('length', undefined, input.value, costs[input.value]);
            return;
        }
        confirmLength();
        persist();
    }));
    lengthInputs.forEach(input => input.addEventListener('change', () => {
        confirmLength();
        updateLength();
        if (written && originalDraft && !preview) {
            const fitted = useFullDraft() || openMusic(input.value) || input.value >= 240 ? originalDraft : fitWrittenLyrics(originalDraft, input.value, wordLimits[input.value], lengthRules[selectedLanguage()]);
            if (!fitted) {
                go(2);
                root.querySelector('#create-v2-writer-error').textContent = writerText.error;
                root.querySelector('#create-v2-writer-error').hidden = false;
                root.querySelector('#create-v2-write').focus();
            } else if (fitted !== lyrics.value) {
                lyrics.value = fitted;
                updateLyrics();
                go(2);
                lyrics.focus();
            }
        }
        persist();
    }));
    chooseLonger.addEventListener('click', () => {
        const longer = lengthInputs.find(input => input.value === chooseLonger.dataset.length);
        if (longer && !longer.disabled) {
            longer.click();
            longer.closest('label').scrollIntoView({block: 'nearest'});
        }
    });
    root.querySelector('#create-v2-shorten-lyrics').addEventListener('click', () => {
        go(2);
        lyrics.focus({preventScroll: true});
    });
    lyrics.addEventListener('input', event => {
        cleanNote.hidden = true;
        pasted = null;
        splitSize = 0;
        checkedText = null;
        checkPanel.hidden = true;
        keptIssues.clear();
        if (event.isTrusted) {
            originalDraft = null;
            root.querySelector('#writer-shortened').hidden = true;
        }
        if (lyricsIdea) lyricsIdea.hidden = true;
        updateLyrics(); persist();
    });
    function advanceLanguage() {
        persist();
        if (editingLanguage) go(2);
        else showChoices();
        editingLanguage = false;
    }
    function offerSwitch(panel) {
        panel.hidden = false;
        panel.querySelector('button:not(:disabled)').focus({preventScroll:true});
        panel.scrollIntoView({block: 'center'});
    }
    nextButton.addEventListener('click', () => {
        if (!screen.hidden) return;
        if (currentStep === 1) return advanceLanguage();
        if (currentStep !== 2) return go(currentStep + 1);
        if (needsLyrics() && !steps) {
            if (keptIdea !== topic.value.trim() && looksLikePoem(topic.value)) return offerSwitch(ideaPoem);
            return writeLyrics();
        }
        if (checkLyrics() || !validateLyrics()) return;
        if (writerEnabled && lyricsTab === 'have' && !written && !keptLyrics.has(lyrics.value) && looksLikeIdea(lyrics.value)) {
            return offerSwitch(lyricsIdea);
        }
        go(3);
    });
    function back() {
        if (!screen.hidden) return go(1);
        if (bedMode || currentStep === 2) return showChoices();
        if (currentStep === 1) {
            if (editingLanguage) go(2);
            else history.back();
            editingLanguage = false;
            return;
        }
        go(currentStep - 1);
    }
    root.querySelector('#create-v2-prev').addEventListener('click', back);
    root.querySelector('#create-v2-top-back').addEventListener('click', back);
    root.querySelectorAll('[data-step-target]').forEach(button => button.addEventListener('click', () => go(button.dataset.stepTarget)));
    root.querySelectorAll('[data-edit-step]').forEach(button => button.addEventListener('click', () => {
        editingLanguage = button.dataset.editStep === '1';
        go(button.dataset.editStep);
    }));
    root.querySelector('#create-v2-close-bed').addEventListener('click', back);
    form.addEventListener('input', persist); form.addEventListener('change', persist);
    root.addEventListener('submit', event => {
        if (event.target !== form) return;
        if (steps && !steps.final()) {
            event.preventDefault(); event.stopImmediatePropagation();
            return steps.advance();
        }
        if (writing || submitting) { event.preventDefault(); event.stopImmediatePropagation(); return; }
        if (!bedMode && currentStep !== 6) { event.preventDefault(); event.stopImmediatePropagation(); nextButton.click(); return; }
        if (!useFullDraft() && !bedMode && written && originalDraft && selectedLength() < 240 && wordCount > wordLimits[selectedLength()]) {
            event.preventDefault(); event.stopImmediatePropagation();
            go(2);
            root.querySelector('#create-v2-write').focus();
            return;
        }
        if (!bedMode && !validateLyrics()) { event.preventDefault(); event.stopImmediatePropagation(); return; }
        if (!form.checkValidity()) {
            event.preventDefault(); event.stopImmediatePropagation(); if (!bedMode) { go(6); root.querySelector('#create-v2-more-options').open = true; }
            const invalid = form.querySelector(':invalid');
            let details = invalid?.closest('details');
            while (details) { details.open = true; details = details.parentElement.closest('details'); }
            invalid?.focus(); return;
        }
        if (!quoteReady) {
            event.preventDefault(); event.stopImmediatePropagation();
            if (quoteRefreshing) return;
            quoteRefreshing = true;
            const oldCost = Number(form.dataset.actionCost), trigger = event.submitter;
            const message = root.querySelector('[data-pricing-message]');
            refreshPrices().then(() => {
                    quoteRefreshing=false;
                    if(Number(form.dataset.actionCost)>oldCost) {message.textContent=root.dataset.priceChanged;message.hidden=false;return;}
                    message.hidden=true;quoteReady=true;form.requestSubmit(trigger);
                }).catch(() => {quoteRefreshing=false;message.textContent=root.dataset.priceUnavailable;message.hidden=false;});
            return;
        }
        quoteReady=false;
        const cost = Number(form.dataset.actionCost);
        if (Number(form.dataset.spendableBalance) < cost) {
            event.preventDefault(); event.stopImmediatePropagation();
            if (!bedMode) go(5);
            window.showCreditOffer(bedMode ? 'create' : 'length', undefined, bedMode ? 'bed' : selectedLength(), Number(form.dataset.actionCost));
            return;
        }
        if (bedMode) { finishSubmission(); event.stopImmediatePropagation(); }
    }, true);
    function finishSubmission() {
        write(draftKey + '.pending', state());
        try { sessionStorage.removeItem(draftKey); } catch { /* Optional storage. */ }
        submitting = true; form.setAttribute('aria-busy', 'true');
        const button = bedMode ? root.querySelector('#create-v2-bed-submit') : submit;
        button.disabled = true;
        if (bedMode) button.textContent = labels.creating;
        else { button.querySelector('[data-submit-text]').textContent = labels.creating; button.querySelector('[data-spinner]').removeAttribute('hidden'); }
    }
    form.addEventListener('submit', event => { if (!event.defaultPrevented) finishSubmission(); });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        // A submitted page restored from history must not resubmit the pending draft.
        if (submitting && read(draftKey + '.pending')) {
            location.reload();
            return;
        }
        submitting = false; form.removeAttribute('aria-busy'); submit.disabled = false; submit.querySelector('[data-submit-text]').textContent = root.dataset.createSong; submit.querySelector('[data-spinner]').setAttribute('hidden', '');
        root.querySelector('#create-v2-bed-submit').disabled = false;
        root.querySelector('#create-v2-bed-submit').textContent = bedSubmitText;
    });
    if (preview) {
        steps = window.createSteps(root, {
            cleanInput, finishSubmission, costs, creditCount, refreshPrices,
            balanceFor(cost) {
                const left = Math.max(0, Number(form.dataset.spendableBalance) - cost);
                return agreeWithCounts(root.dataset.usesTemplate.replace('__CREDITS__', arabicCounts ? creditCount(cost) : cost)
                    .replace('__BALANCE__', arabicCounts ? creditCount(left) : formatNumber(left)));
            },
            soundChips, soundLabels:labels.sound_labels, examples:labels.sound_examples,
            joinedLines: text => lyricChecks(text).filter(item => item.kind === 'join'),
            offerLength: () => window.showCreditOffer('length', undefined, selectedLength(), costs[selectedLength()]),
            resuming, saved, errorStep, oldFields, freshSong, selectedLanguage, selectedLength, selectedVoice,
            setMode, persist, syncWriter, updateLength, confirmLength, suggestLength, unaffordable, formatNumber,
            get durationChanged() { return !!chosenLength && chosenLength !== selectedLength(); },
            get tab() { return lyricsTab; },
            get busy() { return writing || submitting || quoteRefreshing; },
            get written() { return written; },
            get mismatch() { return isMismatch(detectLyricsScript(lyrics.value, config, selectedLanguage()), selectedLanguage(), config); },
            get overLimit() { return !useFullDraft() && written && originalDraft && selectedLength() < 240 && wordCount > wordLimits[selectedLength()]; },
            fitWritten() {
                if (!written || !originalDraft) return;
                const fitted = useFullDraft() || openMusic(selectedLength()) || selectedLength() >= 240 ? originalDraft : fitWrittenLyrics(originalDraft, selectedLength(), wordLimits[selectedLength()], lengthRules[selectedLanguage()]);
                if (fitted) { lyrics.value = fitted; updateLyrics(); persist(); }
            },
            get fitted() {
                if (classicalFit(selectedLength())) {
                    return lengthInputs.find(input => !input.disabled && classicalFit(input.value)?.omitted === 0)?.value;
                }
                return lengthInputs.find(input => !input.disabled && wordCount && wordCount <= wordLimits[input.value])?.value;
            },
            setStep(number) { currentStep = number; furthestStep = Math.max(furthestStep, number); },
            start() {
                if (!freshSong) return;
                freshSong = false;
                const url = new URL(location.href);
                url.searchParams.delete('fresh');
                history.replaceState(history.state, '', url);
            },
            validateIdea() {
                if (!topic.value.trim() || countLyricsCharacters(topic.value, config) > Number(topic.dataset.characterLimit)) {
                    writeLyrics(); // Existing validation returns before making a request.
                    return false;
                }
                if (keptIdea !== topic.value.trim() && looksLikePoem(topic.value)) {
                    offerSwitch(ideaPoem);
                    return false;
                }
                return true;
            },
            write: () => writeLyrics(),
            review: () => go(6),
            fit(seconds) {
                if (openMusic(seconds)) return null;
                const classical = classicalFit(seconds);
                if (classical) return classical;
                return ghazalOmission(lyrics.value, selectedLanguage(), style.value, seconds,
                    JSON.parse(root.dataset.ghazalLimits), wordLimits);
            },
            get balance() {
                return this.balanceFor(Number(form.dataset.actionCost));
            }
        });
    }
    updateStyles(); updateLyrics(); setMode(bedMode);
    if (steps) steps.start();
    else go(currentStep, false);
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('#create-v2');
        if (root) initCreateV2(root);
    });
}
